<?php
declare(strict_types=1);

use Core\Database;

require_once __DIR__ . '/../core/Database.php';

session_start();
header('Cache-Control: no-store');

if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php', true, 303);
    exit;
}

$_SESSION['registro_csrf'] ??= bin2hex(random_bytes(32));

$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
if ($basePath === '/' || $basePath === '.') {
    $basePath = '';
}

$nombreUsuario = '';
$correo = '';
$error = '';

$esc = static fn (string $valor): string =>
    htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$campo = static fn (string $nombre): string =>
    is_string($_POST[$nombre] ?? null) ? $_POST[$nombre] : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nombreUsuario = trim($campo('nombre_usuario'));
    $correo = trim($campo('correo'));
    $password = $campo('password');
    $confirmPassword = $campo('confirmPassword');

    if (!hash_equals($_SESSION['registro_csrf'], $campo('csrf_token'))) {
        http_response_code(403);
        $error = 'El formulario expiró. Recarga la página e inténtalo otra vez.';
    } elseif ($nombreUsuario === '' || strlen($nombreUsuario) > 50) {
        $error = 'Ingresa un nombre de usuario de hasta 50 bytes.';
    } elseif (strlen($correo) > 100 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo electrónico válido de hasta 100 caracteres.';
    } elseif (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        $error = 'Ingresa una contraseña de al menos 8 caracteres y hasta 72 bytes.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        try {
            Database::loadEnv(__DIR__ . '/../.env');
            $pdo = Database::connection();
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                'INSERT INTO dbo.SIG_Usuarios
                    (nombre_usuario, correo, password_hash)
                 VALUES (:nombre_usuario, :correo, :password_hash)'
            );

            $stmt->execute([
                'nombre_usuario' => $nombreUsuario,
                'correo' => $correo,
                'password_hash' => $hash,
            ]);

            unset($_SESSION['registro_csrf']);
            header('Location: login.php?registro=ok', true, 303);
            exit;
        } catch (PDOException $e) {
            $codigoSqlServer = (int) ($e->errorInfo[1] ?? 0);

            if (in_array($codigoSqlServer, [2601, 2627], true)) {
                http_response_code(409);
                $error = 'El nombre de usuario o el correo ya está registrado.';
            } else {
                error_log('[SIG registro] Error SQL Server: ' . $codigoSqlServer);
                http_response_code(500);
                $error = 'No se pudo crear la cuenta en este momento.';
            }
        } catch (Throwable $e) {
            error_log('[SIG registro] ' . $e::class);
            http_response_code(500);
            $error = 'No se pudo crear la cuenta en este momento.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIG | Crear cuenta</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($basePath) ?>/assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<main class="register-container">
    <div class="register-card">
        <a href="dashboard.php" class="register-brand">
            <div class="brand-icon">
                <i class="bi bi-box-seam"></i>
            </div>
            <div>
                <h5>SIG<span>.</span></h5>
                <small>Steam Inventory Gallery</small>
            </div>
        </a>
        <div class="register-heading">
            <span class="eyebrow">BIENVENIDO A SIG</span>
            <h1>Crear una cuenta</h1>
            <p>Regístrate para comenzar a gestionar tus colecciones.</p>
        </div>
        <form id="registerForm" method="post" action="register.php">
    <input type="hidden" name="csrf_token"
           value="<?= $esc($_SESSION['registro_csrf']) ?>">

    <div class="register-field">
        <label for="nombre_usuario">Nombre de usuario</label>
        <div class="register-input">
            <i class="bi bi-person" aria-hidden="true"></i>
            <input type="text" id="nombre_usuario" name="nombre_usuario"
                   maxlength="50" autocomplete="username"
                   value="<?= $esc($nombreUsuario) ?>" required>
        </div>
    </div>

    <div class="register-field">
        <label for="correo">Correo electrónico</label>
        <div class="register-input">
            <i class="bi bi-envelope" aria-hidden="true"></i>
            <input type="email" id="correo" name="correo"
                   maxlength="100" autocomplete="email"
                   value="<?= $esc($correo) ?>" required>
        </div>
    </div>

    <div class="register-field">
        <label for="password">Contraseña</label>
        <div class="register-input">
            <i class="bi bi-lock" aria-hidden="true"></i>
            <input type="password" id="password" name="password"
                   minlength="8" autocomplete="new-password" required>
        </div>
    </div>

    <div class="register-field">
        <label for="confirmPassword">Confirmar contraseña</label>
        <div class="register-input">
            <i class="bi bi-shield-lock" aria-hidden="true"></i>
            <input type="password" id="confirmPassword" name="confirmPassword"
                   minlength="8" autocomplete="new-password" required>
        </div>
    </div>

    <button type="submit" class="register-button">Crear cuenta</button>
</form>
        <div class="register-footer">
            ¿Ya tienes una cuenta?
            <a href="login.php">Iniciar sesión</a>
        </div>
        <div class="register-copyright">
            SIG · Steam Inventory Gallery
        </div>
    </div>
</main>
</body>
</html>