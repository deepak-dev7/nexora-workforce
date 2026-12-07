<?php
declare(strict_types=1);
namespace Nexora\Http;

use Nexora\Policies\Access;
use Nexora\Repositories\Database;
use Nexora\Repositories\Tenant;
use Nexora\Services\Accounts;
use PDOException;
use Throwable;

final class Application
{
    public readonly Accounts $accounts;
    public ?Access $access = null;
    public ?array $user = null;
    public array $memberships = [];
    public readonly string $path;

    public function __construct(public readonly Database $db)
    {
        $this->accounts = new Accounts($db);
        $this->path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
    }

    public function run(): void
    {
        $this->headers();
        session_start([
            'name' => 'nexora_session', 'use_strict_mode' => 1, 'use_only_cookies' => 1, 'cookie_httponly' => 1,
            'cookie_secure' => str_starts_with(env('APP_URL'), 'https://'), 'cookie_samesite' => 'Lax',
            'gc_maxlifetime' => 28800, 'cookie_path' => '/',
        ]);
        $router = new Router();
        require BASE_PATH . '/routes/web.php';
        require BASE_PATH . '/routes/api.php';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        try {
            $this->identify();
            [$class,$action,$permission,$args] = $router->match($method, $this->path);
            if ($permission !== null) {
                if (!$this->access) {
                    if ($this->jsonRequest()) {
                        throw new Problem('Sign in to continue.', 401);
                    }
                    redirect(!empty($_SESSION['expired']) ? '/session-expired' : '/login');
                }
                $this->access->require($permission);
            }
            if ($method === 'POST') {
                $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? '';
                if (!is_string($token) || !hash_equals(csrf(), $token)) {
                    throw new Problem('This form expired. Reload the page and try again.', 419);
                }
            }
            (new $class($this))->$action(...$args);
        } catch (Problem $ex) {
            $this->fail($ex);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $this->fail(new Problem('This conflicts with an existing record. Check identifiers and selections.', 409));
                return;
            }
            $this->unexpected($ex);
        } catch (Throwable $ex) {
            $this->unexpected($ex);
        }
    }

    private function headers(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, private');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if (str_starts_with(env('APP_URL'), 'https://')) {
            header('Strict-Transport-Security: max-age=31536000');
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    }

    private function identify(): void
    {
        if (!isset($_SESSION['user'])) {
            return;
        }
        if (time() - (int) ($_SESSION['last'] ?? 0) > 1800 || time() - (int) ($_SESSION['started'] ?? 0) > 28800) {
            $this->logout(true);
            return;
        }
        $id = (int) $_SESSION['user'];
        $user = $this->db->one('SELECT * FROM users WHERE id=?', [$id]);
        if (!$user || (int) $user['session_version'] !== (int) $_SESSION['version']) {
            $this->logout(true);
            return;
        }
        $memberships = $this->accounts->memberships($id);
        if (!$memberships) {
            $this->logout(true);
            return;
        }
        $org = (int) ($_SESSION['org'] ?? 0);
        $choice = array_column($memberships, null, 'organization_id');
        $actual = $choice[$org] ?? $memberships[0];
        $_SESSION['org'] = (int) $actual['organization_id'];
        $_SESSION['last'] = time();
        $this->user = $user;
        $this->memberships = $memberships;
        $this->access = new Access(new Tenant($this->db, (int) $actual['organization_id'], $id), $actual);
    }

    public function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION = ['user'=>(int) $user['id'], 'version'=>(int) $user['session_version'], 'last'=>time(), 'started'=>time()];
        $this->identify();
        $this->access?->tenant->audit('auth.login','account',(int) $user['id']);
    }

    public function logout(bool $expired = false): void
    {
        $_SESSION = $expired ? ['expired' => true] : [];
        session_regenerate_id(true);
        $this->access = $this->user = null;
        $this->memberships = [];
    }

    public function page(string $view, string $title, array $data = [], string $section = ''): void
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $unread = $this->access ? (int) $this->db->scalar(
            'SELECT COUNT(*) FROM notifications WHERE organization_id=? AND user_id=? AND read_at IS NULL',
            [$this->access->tenant->id,$this->access->tenant->userId]
        ) : 0;
        view_file($this->access ? 'layout' : 'guest-layout', [
            'app'=>$this,'access'=>$this->access,'title'=>$title,'content'=>$view,'payload'=>$data,'flash'=>$flash,'section'=>$section,'unread'=>$unread,
        ]);
    }

    public function jsonRequest(): bool
    {
        return str_starts_with($this->path, '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }

    public function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function unexpected(Throwable $ex): void
    {
        error_log(sprintf('%s in %s:%d [path=%s]', $ex::class, basename($ex->getFile()), $ex->getLine(), mb_substr($this->path,0,160)));
        if (env('APP_ENV') === 'local') {
            error_log($ex->getMessage() . '\n' . $ex->getTraceAsString());
        }
        $this->fail(new Problem('The request could not be completed. Try again or contact your administrator.', 500));
    }

    private function fail(Problem $ex): void
    {
        http_response_code($ex->status);
        if ($this->jsonRequest()) {
            $this->json(['error' => $ex->getMessage()], $ex->status);
            return;
        }
        $this->page('error', 'Request unavailable', ['message'=>$ex->getMessage(),'errorCode'=>$ex->status]);
    }
}
