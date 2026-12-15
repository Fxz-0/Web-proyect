<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

session_start();

header('Cache-Control: no-store');

if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php', true, 303);
    exit;
}

$_SESSION['login_csrf'] ??= bin2hex(random_bytes(32));

$correo = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $correo = is_string($_POST['correo'] ?? null) ? trim($_POST['correo']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $token = $_POST['csrf_token'] ?? null;

    if (!is_string($token) || !hash_equals($_SESSION['login_csrf'], $token)) {
        http_response_code(403);
        $error = 'El formulario expiró. Recarga la página e inténtalo otra vez.';
    } elseif (
        strlen($correo) > 100 ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        $password === '' ||
        strlen($password) > 4096
    ) {
        $error = 'Ingresa un correo válido y tu contraseña.';
    } else {
        try {
            Database::loadEnv(__DIR__ . '/../.env');
            $pdo = Database::connection();

            $stmt = $pdo->prepare(
                "SELECT usuario_id, nombre_usuario, password_hash
                 FROM dbo.SIG_Usuarios
                 WHERE correo = :correo AND estado = 'activo'"
            );
            $stmt->execute(['correo' => $correo]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                $usuario &&
                is_string($usuario['password_hash']) &&
                password_verify($password, $usuario['password_hash'])
            ) {
                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('No se pudo regenerar la sesión.');
                }

                $_SESSION = [
                    'usuario_id'     => (int) $usuario['usuario_id'],
                    'nombre_usuario' => $usuario['nombre_usuario'],
                    'csrf_token'     => bin2hex(random_bytes(32)),
                ];

                header('Location: dashboard.php', true, 303);
                exit;
            }

            $error = 'Correo o contraseña incorrectos.';
        } catch (Throwable $e) {
            error_log('[SIG login] ' . $e::class . ' (código ' . $e->getCode() . ')');
            http_response_code(500);
            $error = 'No se pudo iniciar sesión en este momento.';
        }
    }
}

$esc = static fn (string $valor): string =>
    htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SIG | Iniciar sesión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<main class="register-container">
    <section class="register-card" aria-labelledby="loginTitulo">
        <div class="register-brand">
            <div class="brand-icon"><i class="bi bi-box-seam" aria-hidden="true"></i></div>
            <div>
                <h5>SIG<span>.</span></h5>
                <small>Steam Inventory Gallery</small>
            </div>
        </div>

        <div class="register-heading">
            <span class="eyebrow">BIENVENIDO A SIG</span>
            <h1 id="loginTitulo">Iniciar sesión</h1>
            <p>Ingresa para acceder a tus colecciones.</p>
        </div>

        <?php if ($error !== ''): ?>
            <p class="alert alert-danger" role="alert"><?= $esc($error) ?></p>
        <?php endif; ?>

        <form method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['login_csrf']) ?>">

            <div class="register-field">
                <label for="correo">Correo electrónico</label>
                <div class="register-input">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    <input type="email" id="correo" name="correo" maxlength="100"
                           autocomplete="username" value="<?= $esc($correo) ?>" required>
                </div>
            </div>

            <div class="register-field">
                <label for="password">Contraseña</label>
                <div class="register-input">
                    <i class="bi bi-lock" aria-hidden="true"></i>
                    <input type="password" id="password" name="password"
                           autocomplete="current-password" required>
                </div>
            </div>

            <button type="submit" class="register-button">Iniciar sesión</button>
        </form>

        <div class="register-footer">
            ¿Aún no tienes cuenta? <a href="register.php">Crear cuenta</a>
        </div>
    </section>
</main>
</body>
</html>