<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use Nexora\Domain\Input;
use Nexora\Http\Application;
use Nexora\Http\Problem;

final class AuthController
{
    public function __construct(private readonly Application $app) {}

    public function login(): void
    {
        if ($this->app->access) { redirect('/'); }
        $this->app->page('auth/login','Sign in',['registration'=>$this->app->accounts->canRegister()]);
    }

    public function authenticate(): void
    {
        try {
            $password = $_POST['password'] ?? '';
            if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
                $password = '';
            }
            $user = $this->app->accounts->verify((string) Input::email($_POST), $password, $_SERVER['REMOTE_ADDR'] ?? '');
            $this->app->login($user);
            redirect('/');
        } catch (Problem $ex) {
            http_response_code($ex->status);
            $this->app->page('auth/login','Sign in',['message'=>$ex->getMessage(),'email'=>$_POST['email'] ?? '', 'registration'=>$this->app->accounts->canRegister()]);
        }
    }

    public function onboard(): void
    {
        if (!$this->app->accounts->canRegister()) {
            throw new Problem('Organization setup is unavailable.', 404);
        }
        $this->app->page('auth/onboard','Set up your organization', ['tokenRequired'=>env('APP_ALLOW_REGISTRATION') !== 'true']);
    }

    public function register(): void
    {
        try {
            $id = $this->app->accounts->register($_POST,$_FILES['logo'] ?? []);
            $this->app->login($this->app->db->one('SELECT * FROM users WHERE id=?', [$id]));
            flash('Your organization is ready.');
            redirect('/');
        } catch (Problem $ex) {
            http_response_code($ex->status);
            $this->app->page('auth/onboard','Set up your organization',['message'=>$ex->getMessage(),'tokenRequired'=>env('APP_ALLOW_REGISTRATION') !== 'true']);
        }
    }

    public function forgot(): void
    {
        $this->app->page('auth/password','Reset your password',['mode'=>'forgot','smtp'=>env('SMTP_HOST') !== '' && env('SMTP_FROM') !== '']);
    }

    public function email(): void
    {
        $this->app->accounts->requestReset((string) Input::email($_POST), $_SERVER['REMOTE_ADDR'] ?? '');
        flash('If this account is eligible for email recovery, a reset link can arrive shortly.');
        redirect('/forgot');
    }

    public function reset(): void
    {
        $token = Input::text($_GET, 'token', 64);
        $this->app->page('auth/password','Choose a new password',['mode'=>'reset','token'=>$token]);
    }

    public function applyReset(): void
    {
        $this->app->accounts->reset($_POST);
        $this->app->logout();
        flash('Password changed. Sign in with the new password.');
        redirect('/login');
    }

    public function expired(): void { $this->app->page('auth/expired','Session expired'); }

    public function logout(): void
    {
        $this->app->access?->tenant->audit('auth.logout','account',(int) $this->app->user['id']);
        $this->app->logout();
        redirect('/login');
    }

    public function switch(): void
    {
        $id = Input::id($_POST['organization_id'] ?? null);
        if (!in_array($id,array_map('intval',array_column($this->app->memberships,'organization_id')),true)) {
            throw new Problem('You do not have access to this organization.', 403);
        }
        $_SESSION['org'] = $id;
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        redirect('/');
    }

    public function account(): void
    {
        $user = $this->app->user;
        $history = $this->app->db->all('SELECT attempted_at FROM login_attempts WHERE user_id=? AND successful=1 ORDER BY id DESC LIMIT 10', [$user['id']]);
        $this->app->page('auth/account','Account settings',compact('user','history'),'account');
    }

    public function profile(): void
    {
        $theme = Input::choice($_POST['theme'] ?? null,['light','dark'],'theme');
        $diff = ['theme'=>$theme];
        if (array_key_exists('name',$_POST)) {
            $diff['name'] = Input::text($_POST,'name',150);
        }
        $this->app->db->update('users',$diff,'id=?',[$this->app->user['id']]);
        if ($this->app->jsonRequest()) {
            $this->app->json(['theme'=>$theme]);
            return;
        }
        flash('Account preferences saved.');
        redirect('/account');
    }

    public function changePassword(): void
    {
        $this->app->accounts->changePassword($this->app->user,$_POST);
        $this->app->access->tenant->audit('auth.password_changed','account',(int) $this->app->user['id']);
        $this->app->logout();
        flash('Password changed. Sign in again to continue.');
        redirect('/login');
    }
}
