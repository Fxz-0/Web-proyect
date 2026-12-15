<?php
declare(strict_types=1);

use Core\Database;

// Si se abre steam.php directamente, se muestra dentro del dashboard.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: dashboard.php?modulo=steam', true, 303);
    exit;
}

require_once __DIR__ . '/../core/Database.php';

$usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
if ($usuarioId < 1) {
    header('Location: login.php', true, 303);
    exit;
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];
$mensaje = (string) ($_SESSION['steam_mensaje'] ?? '');
unset($_SESSION['steam_mensaje']);

$esPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$error = '';
$perfil = null;
$items = [];
$steamIdFormulario = '';

final class SteamMensaje extends RuntimeException {}

function esc(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function steamIdValido(mixed $valor): bool
{
    return is_string($valor) && preg_match('/\A[0-9]{1,30}\z/', $valor) === 1;
}

function sigNormalizarSteamId(string $entrada): string
{
    $entrada = trim($entrada);
    $base = '76561197960265728';
    $maximo = '76561202255233023';

    if (
        preg_match('/\A[0-9]{17}\z/', $entrada) === 1
        && strcmp($entrada, $base) > 0
        && strcmp($entrada, $maximo) <= 0
    ) {
        return $entrada;
    }

    if (preg_match('/\A[0-9]{1,10}\z/', $entrada) === 1) {
        $id = ltrim($entrada, '0');

        if ($id !== '' && (strlen($id) < 10 || strcmp($id, '4294967295') <= 0)) {
            // Suma decimal como texto para no perder precisión.
            $a = strrev($base);
            $b = strrev($id);
            $resultado = '';
            $acarreo = 0;

            for ($i = 0; $i < strlen($a); $i++) {
                $suma = (int) $a[$i] + (int) ($b[$i] ?? '0') + $acarreo;
                $resultado .= (string) ($suma % 10);
                $acarreo = intdiv($suma, 10);
            }

            return strrev($resultado);
        }
    }

    throw new SteamMensaje(
        'Ingresa un SteamID64 válido o el ID numérico de amigo de Dota 2.'
    );
}

function leerInventarioSteam(string $steamId): array
{
    $objetos = [];
    $descripciones = [];
    $assets = [];
    $cursor = null;
    $cursores = [];

    if (!function_exists('curl_init')) {
        error_log('[SIG Steam] La extension cURL no esta habilitada en PHP.');
        throw new SteamMensaje(
            'El servidor no tiene cURL habilitado. Activa la extensión curl en PHP y reinicia Apache.'
        );
    }
    for ($pagina = 0; $pagina < 10; $pagina++) {
        $params = ['l' => 'spanish', 'count' => 2000];
        if ($cursor !== null) {
            $params['start_assetid'] = $cursor;
        }

        $url = 'https://steamcommunity.com/inventory/' . $steamId
             . '/570/2?' . http_build_query($params);

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'SIG-PA4/1.0',
        ]);

        try {
            $raw = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($curl);
        }

        if ($status === 403 || $status === 401) {
            throw new SteamMensaje('Steam no permite acceder al inventario. Comprueba que sea público.');
        }
        if ($status === 429) {
            throw new SteamMensaje('Steam limitó las consultas. Espera unos minutos antes de reintentar.');
        }
        if ($status === 404) {
            throw new SteamMensaje('Steam no encontró ese inventario. Revisa el SteamID64.');
        }
        if (!is_string($raw) || $status !== 200) {
            throw new SteamMensaje('No se pudo consultar Steam en este momento.');
        }

        $data = json_decode($raw, true, 512, JSON_BIGINT_AS_STRING);
        if (!is_array($data) || empty($data['success'])) {
            throw new SteamMensaje('Steam no devolvió un inventario disponible.');
        }

        foreach (($data['descriptions'] ?? []) as $d) {
            $class = (string) ($d['classid'] ?? '');
            $instance = (string) ($d['instanceid'] ?? '0');
            if (steamIdValido($class) && steamIdValido($instance)) {
                $descripciones[$class . ':' . $instance] = $d;
            }
        }

        foreach (($data['assets'] ?? []) as $a) {
            $id = (string) ($a['assetid'] ?? '');
            $class = (string) ($a['classid'] ?? '');
            $instance = (string) ($a['instanceid'] ?? '0');

            if (steamIdValido($id) && steamIdValido($class) && steamIdValido($instance)) {
                $assets['a' . $id] = [$id, $class, $instance];
            }
        }

        if (empty($data['more_items'])) {
            foreach ($assets as [$id, $class, $instance]) {
                $d = $descripciones[$class . ':' . $instance] ?? null;
                if ($d === null) {
                    throw new SteamMensaje('Steam devolvió objetos sin descripción. No se guardaron cambios.');
                }

                $icono = (string) ($d['icon_url'] ?? '');
                $imagen = null;
                if (preg_match('/\A[A-Za-z0-9_\/-]{1,400}\z/', $icono)) {
                    $imagen = 'https://community.cloudflare.steamstatic.com/economy/image/' . $icono;
                }

                $rareza = 'Sin clasificar';
                foreach (($d['tags'] ?? []) as $tag) {
                    if (strcasecmp((string) ($tag['category'] ?? ''), 'Rarity') === 0) {
                        $rareza = trim((string) ($tag['localized_tag_name'] ?? '')) ?: $rareza;
                        break;
                    }
                }

                $objetos[] = [
                    'asset_id' => $id,
                    'class_id' => $class,
                    'instance_id' => $instance,
                    'nombre' => trim((string) ($d['name'] ?? '')) ?: 'Objeto de Dota 2',
                    'rareza' => $rareza,
                    'imagen' => $imagen,
                    'tradeable' => (int) !empty($d['tradable']),
                    'marketable' => (int) !empty($d['marketable']),
                ];
            }

            if (!$objetos && (int) ($data['total_inventory_count'] ?? 0) > 0) {
                throw new SteamMensaje('Steam no devolvió los objetos anunciados. No se guardaron cambios.');
            }

            return $objetos;
        }

        $cursor = (string) ($data['last_assetid'] ?? '');
        if (!steamIdValido($cursor) || isset($cursores['a' . $cursor])) {
            throw new SteamMensaje('Steam devolvió una página incompleta. No se guardaron cambios.');
        }
        $cursores['a' . $cursor] = true;
    }

    throw new SteamMensaje('El inventario supera el límite de 10 páginas de esta importación. No se guardaron cambios.');
}

function cargarPerfilSteam(PDO $pdo, int $usuarioId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT jugador_id, steam_id, perfil_url
         FROM dbo.SIG_JugadoresSteam WHERE usuario_id = ?'
    );
    $stmt->execute([$usuarioId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function guardarInventarioSteam(PDO $pdo, int $usuarioId, string $steamId, array $objetos): void
{
    $pdo->beginTransaction();

    try {
        // Serializa importaciones de una misma cuenta SIG y comprueba que sigue activa.
        $cuenta = $pdo->prepare(
            "SELECT usuario_id FROM dbo.SIG_Usuarios WITH (UPDLOCK, HOLDLOCK)
             WHERE usuario_id = ? AND estado = 'activo'"
        );
        $cuenta->execute([$usuarioId]);
        $activa = $cuenta->fetchColumn();
        $cuenta->closeCursor();

        if ($activa === false) {
            throw new SteamMensaje('La cuenta SIG ya no está activa.');
        }

        $actual = cargarPerfilSteam($pdo, $usuarioId);
        if ($actual && (string) $actual['steam_id'] !== $steamId) {
            throw new SteamMensaje('Tu cuenta SIG ya tiene un perfil Steam asociado.');
        }

        $buscar = $pdo->prepare(
            'SELECT jugador_id, usuario_id FROM dbo.SIG_JugadoresSteam WITH (UPDLOCK, HOLDLOCK)
             WHERE steam_id = ?'
        );
        $buscar->execute([$steamId]);
        $jugador = $buscar->fetch(PDO::FETCH_ASSOC);
        $buscar->closeCursor();

        $perfilUrl = 'https://steamcommunity.com/profiles/' . $steamId;

        if ($jugador) {
            if ($jugador['usuario_id'] === null) {
                throw new SteamMensaje(
                    'Ese perfil ya existía sin asignar. Para conservar sus datos, '
                    . 'un administrador debe asociarlo a tu cuenta SIG antes de importar.'
                );
            }

            if ((int) $jugador['usuario_id'] !== $usuarioId) {
                throw new SteamMensaje('Ese perfil ya está asociado a otra cuenta SIG.');
            }

            $jugadorId = (int) $jugador['jugador_id'];
            $stmt = $pdo->prepare(
                'UPDATE dbo.SIG_JugadoresSteam
                 SET perfil_url = ?, fecha_consulta = SYSDATETIME()
                 WHERE jugador_id = ?'
            );
            $stmt->execute([$perfilUrl, $jugadorId]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO dbo.SIG_JugadoresSteam
                    (steam_id, nombre_steam, perfil_url, usuario_id)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$steamId, 'Steam ' . $steamId, $perfilUrl, $usuarioId]);
            $jugadorId = (int) cargarPerfilSteam($pdo, $usuarioId)['jugador_id'];
        }

        $buscarInventario = $pdo->prepare(
            "SELECT TOP (1) inventario_id FROM dbo.SIG_Inventarios
             WHERE jugador_id = ? AND juego = 'Dota 2'
             ORDER BY inventario_id"
        );
        $buscarInventario->execute([$jugadorId]);
        $inventarioId = $buscarInventario->fetchColumn();
        $buscarInventario->closeCursor();

        if ($inventarioId === false) {
            $stmt = $pdo->prepare(
                "INSERT INTO dbo.SIG_Inventarios (jugador_id, juego)
                 VALUES (?, 'Dota 2')"
            );
            $stmt->execute([$jugadorId]);
            $buscarInventario->execute([$jugadorId]);
            $inventarioId = $buscarInventario->fetchColumn();
            $buscarInventario->closeCursor();
        }

        // LEFT antes de convertir a VARCHAR evita cortar caracteres UTF-8 en PHP.
        $buscarRareza = $pdo->prepare(
            'SELECT rareza_id FROM dbo.SIG_Rarezas WITH (UPDLOCK, HOLDLOCK)
             WHERE nombre_rareza = LEFT(CAST(? AS NVARCHAR(4000)), 50)'
        );
        $crearRareza = $pdo->prepare(
            'INSERT INTO dbo.SIG_Rarezas (nombre_rareza)
             VALUES (LEFT(CAST(? AS NVARCHAR(4000)), 50))'
        );

        $buscarItem = $pdo->prepare(
            'SELECT item_id FROM dbo.SIG_Items
             WHERE inventario_id = ? AND asset_id = ?'
        );

        $insertarItem = $pdo->prepare(
            'INSERT INTO dbo.SIG_Items
                 (inventario_id, asset_id, class_id, instance_id, rareza_id,
                  nombre_item, imagen_url, es_tradeable, es_marketable)
             VALUES (?, ?, ?, ?, ?, LEFT(CAST(? AS NVARCHAR(4000)), 150), ?, ?, ?)'
        );

        $actualizarItem = $pdo->prepare(
            'UPDATE dbo.SIG_Items
             SET class_id = ?, instance_id = ?, rareza_id = ?,
                 nombre_item = LEFT(CAST(? AS NVARCHAR(4000)), 150),
                 imagen_url = ?, es_tradeable = ?, es_marketable = ?
             WHERE item_id = ?'
        );

        // Orden estable para que dos importaciones adquieran los bloqueos de rareza
        // en el mismo orden. Se guarda una sola consulta de rareza por nombre.
        usort($objetos, static fn ($a, $b): int => strcmp($a['rareza'], $b['rareza']));
        $rarezas = [];

        foreach ($objetos as $item) {
            $rareza = $item['rareza'];

            if (!isset($rarezas[$rareza])) {
                $buscarRareza->execute([$rareza]);
                $rarezaId = $buscarRareza->fetchColumn();
                $buscarRareza->closeCursor();

                if ($rarezaId === false) {
                    $crearRareza->execute([$rareza]);
                    $buscarRareza->execute([$rareza]);
                    $rarezaId = $buscarRareza->fetchColumn();
                    $buscarRareza->closeCursor();
                }

                $rarezas[$rareza] = (int) $rarezaId;
            }

            $campos = [
                $item['class_id'], $item['instance_id'], $rarezas[$rareza],
                $item['nombre'], $item['imagen'], $item['tradeable'], $item['marketable'],
            ];

            $buscarItem->execute([$inventarioId, $item['asset_id']]);
            $itemId = $buscarItem->fetchColumn();
            $buscarItem->closeCursor();

            if ($itemId === false) {
                $insertarItem->execute(array_merge([$inventarioId, $item['asset_id']], $campos));
            } else {
                $actualizarItem->execute(array_merge($campos, [$itemId]));
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE dbo.SIG_Inventarios SET fecha_actualizacion = SYSDATETIME()
             WHERE inventario_id = ?'
        );
        $stmt->execute([$inventarioId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

try {
    Database::loadEnv(__DIR__ . '/../.env');
    $pdo = Database::connection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare(
        "SELECT 1 FROM dbo.SIG_Usuarios WHERE usuario_id = ? AND estado = 'activo'"
    );
    $stmt->execute([$usuarioId]);
    $activa = $stmt->fetchColumn();
    $stmt->closeCursor();

    if ($activa === false) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php', true, 303);
        exit;
    }

    $perfil = cargarPerfilSteam($pdo, $usuarioId);

    if ($esPost) {
        try {
            $token = $_POST['csrf_token'] ?? null;
            if (!is_string($token) || !hash_equals($csrf, $token)) {
                http_response_code(403);
                throw new SteamMensaje('El formulario expiró. Recarga la página.');
            }

            $entrada = $_POST['steam_id'] ?? '';
            $steamIdFormulario = is_string($entrada) ? trim($entrada) : '';
            $steamId = sigNormalizarSteamId(
                (string) ($perfil['steam_id'] ?? $steamIdFormulario)
            );

            $objetos = leerInventarioSteam($steamId);
            guardarInventarioSteam($pdo, $usuarioId, $steamId, $objetos);

            $_SESSION['steam_mensaje'] = count($objetos) > 0
                ? 'Importación completada: ' . count($objetos) . ' objetos procesados.'
                : 'Perfil asociado. Steam devolvió un inventario vacío.';
            header('Location: dashboard.php?modulo=steam', true, 303);
            exit;
        } catch (SteamMensaje $e) {
            $error = $e->getMessage();
        }
    }

    if ($perfil) {
        $stmt = $pdo->prepare(
            "SELECT TOP (100) i.item_id, i.nombre_item, i.imagen_url, r.nombre_rareza
             FROM dbo.SIG_Items AS i
             INNER JOIN dbo.SIG_Inventarios AS v ON v.inventario_id = i.inventario_id
             INNER JOIN dbo.SIG_JugadoresSteam AS j ON j.jugador_id = v.jugador_id
             INNER JOIN dbo.SIG_Rarezas AS r ON r.rareza_id = i.rareza_id
             WHERE j.usuario_id = ? AND v.juego = 'Dota 2'
             ORDER BY i.item_id DESC"
        );
        $stmt->execute([$usuarioId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    error_log('[SIG Steam] ' . $e::class . ' (' . $e->getCode() . ')');
    http_response_code(500);
    $error = 'No se pudo completar la operación. Revisa la migración y el log de PHP.';
}

// dashboard.php llama a esta función en el lugar donde va el contenido.
$vistaSteam = function () use ($mensaje, $error, $perfil, $items, $csrf, $steamIdFormulario): void {
?>
            <section class="panel mb-4" aria-labelledby="steam-titulo">
                <h1 id="steam-titulo" class="h4">Inventario de Dota 2</h1>

                <?php if ($mensaje !== ''): ?>
                    <p class="alert alert-success" role="status"><?= esc($mensaje) ?></p>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                    <p class="alert alert-danger" role="alert"><?= esc($error) ?></p>
                <?php endif; ?>

                <form method="post" action="dashboard.php?modulo=steam">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                    <?php if ($perfil): ?>
                        <p>SteamID64 asociado: <strong><?= esc((string) $perfil['steam_id']) ?></strong></p>
                    <?php else: ?>
                        <div class="register-field">
                            <label for="steam_id">SteamID64 o ID de amigo de Dota 2</label>
                            <div class="register-input">
                                <i class="bi bi-steam" aria-hidden="true"></i>
                                <input id="steam_id" name="steam_id" type="text"
                                       inputmode="numeric" pattern="([0-9]{1,10}|[0-9]{17})" maxlength="17"
                                       value="<?= esc($steamIdFormulario) ?>" required>
                            </div>
                        </div>
                        <p>El inventario debe ser público. La asociación no verifica la propiedad del perfil.</p>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-outline-primary">
                        <?= $perfil ? 'Actualizar inventario' : 'Asociar e importar inventario' ?>
                    </button>
                </form>
            </section>

            <section class="panel" aria-labelledby="objetos-titulo">
                <h2 id="objetos-titulo" class="h5">Objetos guardados</h2>
                <?php if (!$items): ?>
                    <p class="mb-0">Todavía no hay objetos guardados para esta cuenta.</p>
                <?php else: ?>
                    <p>Hasta 100 objetos recientes. La importación guarda también los demás.</p>
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
                        <?php foreach ($items as $item): ?>
                            <?php $imagen = (string) ($item['imagen_url'] ?? ''); ?>
                            <div class="col">
                                <article class="stat-card h-100 p-3">
                                    <?php if (str_starts_with($imagen, 'https://community.cloudflare.steamstatic.com/economy/image/')): ?>
                                        <img class="img-fluid mb-2" src="<?= esc($imagen) ?>"
                                             alt="" loading="lazy" width="128" height="96">
                                    <?php endif; ?>
                                    <h3 class="h6"><?= esc((string) $item['nombre_item']) ?></h3>
                                    <p class="mb-0"><?= esc((string) $item['nombre_rareza']) ?></p>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
<?php
};