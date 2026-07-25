<?php
declare(strict_types=1);

namespace AnalyticsLite\Controllers;

use AnalyticsLite\Core\Session;
use AnalyticsLite\Core\View;
use AnalyticsLite\Security\Auth;
use AnalyticsLite\Services\IpAnonymizer;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            $this->redirect('/');
        }
        $error = (string) Session::get('flash_error', '');
        Session::forget('flash_error');
        View::renderBare('login', ['error' => $error]);
    }

    public function login(): void
    {
        $email = (string) $this->post('email', '');
        $pass  = (string) $this->post('password', '');

        $ipPrefix = IpAnonymizer::prefix(IpAnonymizer::clientIp());
        if (Auth::isLockedOut($ipPrefix)) {
            Session::set('flash_error', 'Muitas tentativas. Tente novamente mais tarde.');
            $this->redirect('/login');
        }

        if ($email === '' || $pass === '' || !Auth::attempt($email, $pass)) {
            Session::set('flash_error', 'E-mail ou senha inválidos.');
            $this->redirect('/login');
        }

        $this->redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect('/login');
    }
}
