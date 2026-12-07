<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Policies\Access;
use Nexora\Repositories\Database;
use Nexora\Repositories\Tenant;
use PHPMailer\PHPMailer\PHPMailer;

final class Accounts
{
    public const CATEGORIES = ['Manufacturing', 'Factory', 'Retail', 'Corporate', 'Services', 'Construction', 'Small business', 'Education', 'Other'];
    public const CURRENCIES = ['INR', 'USD', 'EUR', 'GBP', 'JPY'];

    public function __construct(private readonly Database $db) {}

    public function memberships(int $userId): array
    {
        return $this->db->all(
            'SELECT m.*,o.name,o.is_demo,s.timezone FROM organization_memberships m
             JOIN organizations o ON o.id=m.organization_id JOIN organization_settings s ON s.organization_id=o.id
             WHERE m.user_id=? AND m.active=1 ORDER BY o.name,o.id', [$userId]
        );
    }

    public function canRegister(): bool
    {
        if (env('APP_ALLOW_REGISTRATION') === 'true') {
            return true;
        }
        return env('APP_SETUP_TOKEN') !== '' && !(int) $this->db->scalar('SELECT COUNT(*) FROM organizations');
    }

    public function register(array $data, array $logo): int
    {
        $name = Input::text($data, 'name', 150, true, 'Organization name');
        $owner = Input::text($data, 'owner_name', 150);
        $admin = Input::email($data, 'administrator_email');
        $pass = Input::password($data);
        if ($pass !== ($data['password_confirmation'] ?? null)) {
            throw new Problem('The passwords must match.');
        }
        return $this->db->transaction(function () use ($data, $name, $owner, $admin, $pass, $logo) {
            $this->db->query('SELECT id FROM installation_lock WHERE id=1 FOR UPDATE');
            if (!$this->canRegister() || (env('APP_ALLOW_REGISTRATION') !== 'true'
                && !hash_equals(env('APP_SETUP_TOKEN'), (string) ($data['setup_token'] ?? '')))) {
                throw new Problem('Organization setup is unavailable.', 403);
            }
            if ($this->db->scalar('SELECT id FROM users WHERE email=?', [$admin])) {
                throw new Problem('That administrator email is already in use.');
            }
            $org = $this->createOrganization($data + ['name' => $name, 'owner_name' => $owner]);
            $user = $this->db->insert('users', ['name' => $owner, 'email' => $admin, 'password_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
            $this->db->insert('organization_memberships', ['organization_id' => $org, 'user_id' => $user, 'role_id' => 'admin']);
            $tenant = new Tenant($this->db, $org, $user);
            if (Files::provided($logo)) {
                $file = (new Files($tenant))->store($logo, 'brand', true);
                $this->db->update('organizations', ['logo_id' => $file], 'id=?', [$org]);
            }
            $tenant->audit('organization.created', 'organization', $org);
            return $user;
        });
    }

    public function createOrganization(array $data, bool $demo = false): int
    {
        $org = $this->db->insert('organizations', $this->organizationFields($data) + ['is_demo' => (int) $demo]);
        $this->db->insert('organization_settings', ['organization_id' => $org] + $this->settingFields($data));
        foreach (['Casual leave' => 10, 'Sick leave' => 8, 'Earned leave' => 12, 'Unpaid leave' => 0] as $label => $days) {
            $this->db->insert('leave_types', ['organization_id' => $org, 'name' => $label, 'paid' => (int) ($days > 0), 'annual_days' => $days]);
        }
        foreach (['Salaries', 'Rent', 'Electricity', 'Transportation', 'Raw materials', 'Maintenance', 'Office supplies', 'Marketing', 'Miscellaneous'] as $label) {
            $this->db->insert('expense_categories', ['organization_id' => $org, 'name' => $label, 'payroll_related' => (int) ($label === 'Salaries')]);
        }
        return $org;
    }

    public function organizationFields(array $data): array
    {
        return [
            'name' => Input::text($data, 'name', 150, true, 'Organization name'),
            'category' => Input::choice($data['category'] ?? '', self::CATEGORIES, 'business category'),
            'owner_name' => Input::text($data, 'owner_name', 150),
            'address' => Input::text($data, 'address', 1000, false),
            'phone' => Input::text($data, 'phone', 40, false),
            'email' => Input::email($data, 'email', false),
            'gstin' => Input::text($data, 'gstin', 30, false, 'Tax registration number'),
        ];
    }

    public function settingFields(array $data): array
    {
        $timezone = Input::choice($data['timezone'] ?? 'Asia/Kolkata', \DateTimeZone::listIdentifiers(), 'time zone');
        $accent = $data['accent'] ?? '#4F46E5';
        if (!is_string($accent) || !preg_match('/^#[0-9a-f]{6}$/i', $accent)) {
            throw new Problem('Enter a valid accent color.');
        }
        $prefixes = [];
        foreach (['invoice_prefix' => 'INV', 'quote_prefix' => 'QUO'] as $key => $default) {
            $prefix = strtoupper(Input::text($data + [$key => $default], $key, 15));
            if (!preg_match('/^[A-Z0-9][A-Z0-9-]*$/', $prefix)) {
                throw new Problem('Number prefixes can use letters, digits and hyphens.');
            }
            $prefixes[$key] = $prefix;
        }
        return [
            'currency' => Input::choice($data['currency'] ?? 'INR', self::CURRENCIES, 'currency'),
            'timezone' => $timezone,
            'fiscal_start' => Input::integer($data['fiscal_start'] ?? 4, 1, 12, 'Financial year start month'),
            'workdays' => Input::workdays($data['workdays'] ?? [1,2,3,4,5,6]),
            'standard_minutes' => Input::integer($data['standard_minutes'] ?? 480, 1, 1440, 'Standard working minutes'),
            'attendance_policy' => Input::choice($data['attendance_policy'] ?? 'recorded', ['recorded', 'scheduled'], 'attendance policy'),
            'payroll_cycle' => Input::choice($data['payroll_cycle'] ?? 'monthly', ['monthly'], 'payroll cycle'),
            'proration' => Input::choice($data['proration'] ?? 'scheduled', ['scheduled', 'calendar'], 'proration'),
            'overtime_percent' => Input::integer($data['overtime_percent'] ?? 150, 0, 1000, 'Overtime multiplier percent'),
            'paid_hourly_leave' => (int) (($data['paid_hourly_leave'] ?? '1') === '1'),
            'default_tax_bps' => Input::integer($data['default_tax_bps'] ?? 0, 0, 10000, 'Default tax in basis points'),
            'accent' => $accent,
            'template' => Input::choice($data['template'] ?? 'modern', ['modern', 'corporate', 'classic', 'manufacturing', 'compact'], 'document template'),
            'payment_instructions' => Input::text($data, 'payment_instructions', 2000, false),
            'invoice_terms' => Input::text($data, 'invoice_terms', 2000, false),
            'invoice_footer' => Input::text($data, 'invoice_footer', 500, false),
            'date_format' => Input::choice($data['date_format'] ?? 'd M Y', ['d M Y', 'd/m/Y', 'm/d/Y', 'Y-m-d'], 'date format'),
            'expense_approval' => (int) (($data['expense_approval'] ?? '') === '1'),
        ] + $prefixes;
    }

    public function verify(string $email, string $password, string $ip): array
    {
        $key = hash('sha256', strtolower($email) . '|' . $ip);
        $ipKey = hash('sha256', $ip);
        $attempt = $this->rate('login:' . $ipKey, function () use ($key, $ipKey) {
            $emailAttempts = $this->db->scalar(
                'SELECT COUNT(*) FROM login_attempts WHERE key_hash=? AND successful=0 AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE', [$key]
            );
            $ipAttempts = $this->db->scalar(
                'SELECT COUNT(*) FROM login_attempts WHERE ip_hash=? AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE', [$ipKey]
            );
            if ($emailAttempts >= 8 || $ipAttempts >= 40) {
                throw new Problem('Too many sign-in attempts. Try again in 15 minutes.', 429);
            }
            return $this->db->insert('login_attempts', ['key_hash' => $key, 'ip_hash' => $ipKey]);
        });
        $user = $this->db->one('SELECT * FROM users WHERE email=?', [$email]);
        $hash = $user['password_hash'] ?? '$2y$12$LQv3c1yqBWVHxkd0LHAkCOYz6TtxDbvpr/CkYwbZmvGzsLGtP34w6';
        if (!password_verify($password, $hash) || !$user || !$this->memberships((int) $user['id'])) {
            throw new Problem('The email or password is incorrect.', 401);
        }
        $this->db->update('login_attempts', ['successful' => 1, 'user_id' => $user['id']], 'id=?', [$attempt]);
        return $user;
    }

    private function rate(string $key, callable $work): mixed
    {
        $lock = substr($key, 0, 64);
        if (!(int) $this->db->scalar('SELECT GET_LOCK(?, 3)', [$lock])) {
            throw new Problem('Try again in a moment.', 429);
        }
        try {
            return $work();
        } finally {
            $this->db->scalar('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public function requestReset(string $email, string $ip): void
    {
        if (env('SMTP_HOST') === '' || env('SMTP_FROM') === '') {
            return;
        }
        $hash = hash('sha256', 'reset|' . $ip);
        $allowed = false;
        $this->rate('reset:' . $hash, function () use ($hash, &$allowed) {
            if ($this->db->scalar('SELECT COUNT(*) FROM login_attempts WHERE ip_hash=? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE', [$hash]) < 6) {
                $this->db->insert('login_attempts', ['key_hash' => $hash, 'ip_hash' => $hash]);
                $allowed = true;
            }
        });
        $user = $allowed ? $this->db->one('SELECT id,email FROM users WHERE email=?', [$email]) : null;
        if (!$user) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $this->db->insert('password_reset_tokens', [
            'user_id' => $user['id'], 'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 1800),
        ]);
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Timeout = 12;
            $mail->Host = env('SMTP_HOST');
            $mail->Port = (int) env('SMTP_PORT', '587');
            $mail->SMTPSecure = env('SMTP_TLS', 'tls');
            $mail->SMTPAuth = env('SMTP_USERNAME') !== '';
            $mail->Username = env('SMTP_USERNAME');
            $mail->Password = env('SMTP_PASSWORD');
            $mail->setFrom(env('SMTP_FROM'), 'NEXORA Workforce');
            $mail->addAddress($user['email']);
            $mail->Subject = 'Reset your NEXORA Workforce password';
            $base = env('APP_RESET_BASE_URL') ?: env('APP_URL');
            $mail->Body = "This link expires in 30 minutes.\n" . rtrim($base, '/') . '/reset?' . http_build_query(['token' => $token]);
            $mail->send();
        } catch (\Throwable) {
            error_log('Password reset email could not be sent by the configured SMTP service.');
        }
    }

    public function reset(array $data): void
    {
        $token = Input::text($data, 'token', 64);
        $pass = Input::password($data);
        if (($data['password_confirmation'] ?? '') !== $pass) {
            throw new Problem('The passwords must match.');
        }
        $this->db->transaction(function () use ($token, $pass) {
            $row = $this->db->one('SELECT * FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE', [hash('sha256', $token)]);
            if (!$row) {
                throw new Problem('This reset link is invalid or has expired.');
            }
            $this->db->query('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $row['user_id']]);
            $this->db->query('UPDATE password_reset_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL', [$row['user_id']]);
        });
    }

    public function changePassword(array $user, array $data): void
    {
        if (!password_verify((string) ($data['current_password'] ?? ''), $user['password_hash'])) {
            throw new Problem('Enter your current password.');
        }
        $pass = Input::password($data);
        if (($data['password_confirmation'] ?? '') !== $pass) {
            throw new Problem('The passwords must match.');
        }
        $this->db->transaction(function () use ($user, $pass) {
            if (!$this->db->query('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=? AND session_version=?', [password_hash($pass, PASSWORD_DEFAULT), $user['id'], $user['session_version']])->rowCount()) {
                throw new Problem('Sign in again to change your password.', 409);
            }
            $this->db->query('UPDATE password_reset_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL', [$user['id']]);
        });
    }

    public function saveMember(Tenant $tenant, int $id, array $data): void
    {
        $role = Input::choice($data['role_id'] ?? '', array_keys(Access::ROLES), 'role');
        $employee = empty($data['employee_id']) ? null : Input::id($data['employee_id']);
        if ($employee !== null) {
            $tenant->find('employees', $employee);
        }
        if (in_array($role, ['employee', 'supervisor'], true) && !$employee) {
            throw new Problem('Link an employee for this role.');
        }
        $active = (int) (($data['active'] ?? '') === '1');
        $this->db->transaction(function () use ($tenant, $id, $data, $role, $employee, $active) {
            $this->db->query('SELECT id FROM organizations WHERE id=? FOR UPDATE', [$tenant->id]);
            if ($id) {
                $old = $this->db->one('SELECT * FROM organization_memberships WHERE organization_id=? AND user_id=? FOR UPDATE', [$tenant->id, $id])
                    ?? throw new Problem('Membership unavailable.', 404);
                if (($id === $tenant->userId || $old['role_id'] === 'admin') && ($role !== 'admin' || !$active)) {
                    $count = (int) $this->db->scalar("SELECT COUNT(*) FROM organization_memberships WHERE organization_id=? AND role_id='admin' AND active=1 AND user_id<>?", [$tenant->id, $id]);
                    if (!$count) {
                        throw new Problem('Keep at least one active organization administrator.');
                    }
                }
                $this->db->update('organization_memberships', ['role_id' => $role, 'employee_id' => $employee, 'active' => $active], 'organization_id=? AND user_id=?', [$tenant->id, $id]);
            } else {
                $email = Input::email($data);
                if ($this->db->scalar('SELECT id FROM users WHERE email=?', [$email])) {
                    throw new Problem('An account already uses this email. An installation administrator can link an existing account with the membership CLI.');
                }
                $id = $this->db->insert('users', ['name' => Input::text($data, 'name', 150), 'email' => $email, 'password_hash' => password_hash(Input::password($data), PASSWORD_DEFAULT)]);
                $tenant->insert('organization_memberships', ['user_id' => $id, 'role_id' => $role, 'employee_id' => $employee, 'active' => $active]);
            }
            $tenant->audit('membership.updated', 'user', $id, ['role' => $role, 'active' => $active]);
        });
    }
}
