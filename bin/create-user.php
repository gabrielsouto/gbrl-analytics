<?php
/**
 * Create (or reset the password of) an admin user.
 *
 *   php bin/create-user.php admin@example.com "Nome Exibido"
 *      -> prompts for a password (hidden if the terminal allows)
 *   php bin/create-user.php admin@example.com "Nome" --password="s3nha-forte"
 *
 * Passwords are stored only as password_hash() (bcrypt) values.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use AnalyticsLite\Repositories\UserRepository;

$args = $argv;
array_shift($args);

$password = null;
$positional = [];
foreach ($args as $a) {
    if (str_starts_with($a, '--password=')) {
        $password = substr($a, 11);
    } else {
        $positional[] = $a;
    }
}

$email = $positional[0] ?? null;
$name  = $positional[1] ?? '';

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php bin/create-user.php <email> [\"Nome\"] [--password=...]\n");
    exit(1);
}

if ($password === null) {
    fwrite(STDOUT, "Senha para {$email}: ");
    // Hide input only on POSIX shells; Windows has no stty (skip silently).
    $isWindows = stripos(PHP_OS_FAMILY, 'Windows') !== false;
    if (!$isWindows) {
        @shell_exec('stty -echo 2>/dev/null');
    }
    $password = trim((string) fgets(STDIN));
    if (!$isWindows) {
        @shell_exec('stty echo 2>/dev/null');
    }
    fwrite(STDOUT, "\n");
}

if (strlen($password) < 10) {
    fwrite(STDERR, "A senha deve ter ao menos 10 caracteres.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$existing = UserRepository::findByEmail($email);

if ($existing) {
    UserRepository::updatePassword((int) $existing['id'], $hash);
    fwrite(STDOUT, "Senha atualizada para usuário existente {$email}.\n");
} else {
    $id = UserRepository::create($email, $hash, $name !== '' ? $name : $email);
    fwrite(STDOUT, "Usuário criado (#{$id}): {$email}\n");
}
exit(0);
