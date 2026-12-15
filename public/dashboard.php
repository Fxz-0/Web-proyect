<?php
session_start();

header('Cache-Control: no-store');

if ((int) ($_SESSION['usuario_id'] ?? 0) < 1) {
    header('Location: login.php', true, 303);
    exit;
}

$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));

if ($basePath === '/' || $basePath === '.') {
    $basePath = '';
}

$apiUrl = $basePath . '/api';
$mostrarSteam = ($_GET['modulo'] ?? '') === 'steam';

require_once __DIR__ . '/steam.php';

$nombreUsuario = trim((string) ($_SESSION['nombre_usuario'] ?? '')) ?: 'Usuario';
preg_match('/\A.{1,2}/us', $nombreUsuario, $m);
$iniciales = strtoupper($m[0] ?? 'U');

$tituloModulo = $mostrarSteam ? 'Steam e inventario' : 'Panel principal';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIG | Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<div class="app-layout">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-icon">
                <i class="bi bi-box-seam"></i>
            </div>
            <div>
                <h5>SIG<span>.</span></h5>
                <small>Steam Inventory Gallery</small>
            </div>
        </div>
        <div class="sidebar-label">MENÚ PRINCIPAL</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" data-vista="panel"
               class="nav-link<?= !$mostrarSteam ? ' active' : '' ?>">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>Dashboard</span>
            </a>

            <a href="dashboard.php?modulo=steam" data-vista="steam"
               class="nav-link<?= $mostrarSteam ? ' active' : '' ?>">
                <i class="bi bi-steam"></i>
                <span>Mi perfil Steam</span>
            </a>

            <a href="dashboard.php?modulo=steam#objetos-titulo" data-vista="steam" class="nav-link">
                <i class="bi bi-backpack-fill"></i>
                <span>Inventario</span>
            </a>

            <div class="sidebar-label mt-4">PERSONALIZACIÓN</div>

            <a href="#" class="nav-link">
                <i class="bi bi-images"></i>
                <span>Galerías</span>
            </a>

            <a href="#" class="nav-link">
                <i class="bi bi-people"></i>
                <span>Usuarios</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-status">
                <span class="status-dot"></span>
                <span>Panel de administración</span>
            </div>
            <small>SIG System · PA4</small>
        </div>
    </aside>

    <!-- CONTENIDO -->
    <main class="main-content">

        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="menu-toggle" id="menuToggle">
                    <i class="bi bi-list"></i>
                </button>
                <div>
                    <div class="breadcrumb-text" id="miga">SIG / <?= $mostrarSteam ? 'Steam' : 'Dashboard' ?></div>
                    <h6 class="mb-0" id="tituloModulo"><?= esc($tituloModulo) ?></h6>
                </div>
            </div>

            <div class="topbar-right">
                <div class="api-indicator" id="apiStatus">
                    <span class="status-dot"></span>
                    <span>Comprobando API...</span>
                </div>
                <div class="user-avatar" aria-hidden="true"><?= esc($iniciales) ?></div>
                <div class="small lh-sm">
                    <span class="d-block text-secondary">Conectado como</span>
                    <strong><?= esc($nombreUsuario) ?></strong>
                </div>
                <form method="post" action="logout.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Cerrar sesión">
                        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                        <span class="d-none d-md-inline">Salir</span>
                    </button>
                </form>
            </div>
        </header>

        <section class="dashboard-container">

            <div id="vista-panel"<?= $mostrarSteam ? ' hidden' : '' ?>>
            <?php if ($mostrarSteam): ?>
            <?php $vistaSteam(); ?>
            <?php else: ?>
            <div class="welcome-section">
                <div>
                    <span class="eyebrow">STEAM INVENTORY GALLERY</span>
                    <h1>Bienvenido, <span><?= esc($nombreUsuario) ?></span></h1>
                    <p>Administra y visualiza los datos de tu colección de Dota 2.</p>
                </div>

                <div class="welcome-icon">
                    <i class="bi bi-controller"></i>
                </div>
            </div>

            <!-- ESTADÍSTICAS -->
            <div class="section-heading">
                <div>
                    <h5>Resumen general</h5>
                    <p>Estado actual de los registros del sistema.</p>
                </div>
                <span class="live-label">
                    <span class="status-dot"></span>
                    Datos de la API
                </span>
            </div>

            <div class="stats-grid">

                <article class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon purple">
                            <i class="bi bi-people-fill"></i>
                        </div>
                        <span class="stat-tag">REGISTROS</span>
                    </div>
                    <h2 id="totalUsuarios">--</h2>
                    <p>Usuarios registrados</p>
                    <div class="stat-bottom">Base de datos SIG</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-steam"></i>
                        </div>
                        <span class="stat-tag">STEAM</span>
                    </div>
                    <h2 id="totalJugadores">--</h2>
                    <p>Jugadores vinculados</p>
                    <div class="stat-bottom">Perfiles registrados</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon cyan">
                            <i class="bi bi-backpack-fill"></i>
                        </div>
                        <span class="stat-tag">COLECCIÓN</span>
                    </div>
                    <h2 id="totalInventarios">--</h2>
                    <p>Inventarios registrados</p>
                    <div class="stat-bottom">Inventarios almacenados</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon gold">
                            <i class="bi bi-gem"></i>
                        </div>
                        <span class="stat-tag">ITEMS</span>
                    </div>
                    <h2 id="totalItems">--</h2>
                    <p>Ítems registrados</p>
                    <div class="stat-bottom">Catálogo de objetos</div>
                </article>

            </div>

            <!-- SEGUNDA FILA -->
            <div class="content-grid">

                <section class="panel">
                    <div class="panel-header">
                        <div>
                            <h5>Accesos rápidos</h5>
                            <p>Explora los módulos del sistema.</p>
                        </div>
                        <i class="bi bi-grid text-secondary"></i>
                    </div>

                    <div class="quick-actions">
                        <a href="dashboard.php?modulo=steam" data-vista="steam" class="quick-action">
                            <div class="quick-icon purple">
                                <i class="bi bi-person-plus"></i>
                            </div>
                            <div>
                                <strong>Jugadores Steam</strong>
                                <small>Gestionar perfiles</small>
                            </div>
                            <i class="bi bi-arrow-up-right ms-auto"></i>
                        </a>

                        <a href="dashboard.php?modulo=steam#objetos-titulo" data-vista="steam" class="quick-action">
                            <div class="quick-icon blue">
                                <i class="bi bi-backpack"></i>
                            </div>
                            <div>
                                <strong>Inventarios</strong>
                                <small>Consultar registros</small>
                            </div>
                            <i class="bi bi-arrow-up-right ms-auto"></i>
                        </a>

                        <a href="#" class="quick-action">
                            <div class="quick-icon cyan">
                                <i class="bi bi-gem"></i>
                            </div>
                            <div>
                                <strong>Catálogo de ítems</strong>
                                <small>Administrar objetos</small>
                            </div>
                            <i class="bi bi-arrow-up-right ms-auto"></i>
                        </a>

                        <a href="#" class="quick-action">
                            <div class="quick-icon gold">
                                <i class="bi bi-images"></i>
                            </div>
                            <div>
                                <strong>Galerías</strong>
                                <small>Ver colecciones</small>
                            </div>
                            <i class="bi bi-arrow-up-right ms-auto"></i>
                        </a>
                    </div>
                </section>

                <section class="panel system-panel">
                    <div class="panel-header">
                        <div>
                            <h5>Estado del sistema</h5>
                            <p>Conexiones y servicios.</p>
                        </div>
                        <i class="bi bi-activity text-secondary"></i>
                    </div>

                    <div class="system-item">
                        <div class="system-icon"><i class="bi bi-hdd-stack"></i></div>
                        <div>
                            <strong>API REST SIG</strong>
                            <small>Servicio de aplicación</small>
                        </div>
                        <span class="system-state" id="restState">Verificando</span>
                    </div>

                    <div class="system-item">
                        <div class="system-icon"><i class="bi bi-database"></i></div>
                        <div>
                            <strong>SQL Server</strong>
                            <small>Base de datos</small>
                        </div>
                        <span class="system-state" id="dbState">Verificando</span>
                    </div>

                    <div class="system-item">
                        <div class="system-icon"><i class="bi bi-steam"></i></div>
                        <div>
                            <strong>Steam Community</strong>
                            <small>Integración externa</small>
                        </div>
                        <span class="system-state state-pending">Pendiente</span>
                    </div>
                </section>

            </div>

            </div><!-- /vista-panel -->

            <div id="vista-steam"<?= $mostrarSteam ? '' : ' hidden' ?>>
                <?php $vistaSteam(); ?>
            </div>

            <footer class="dashboard-footer">
                <?php endif; ?>
                <span>SIG · Steam Inventory Gallery</span>
                <span>Proyecto académico · ISIL</span>
            </footer>

        </section>
    </main>
</div>

<script>
    window.SIG_API_URL = <?= json_encode($apiUrl) ?>;
</script>
<script src="<?= htmlspecialchars($basePath) ?>/assets/js/dashboard.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function () {
    function mostrar(vista) {
        const esSteam = vista === 'steam';
        document.getElementById('vista-panel').hidden = esSteam;
        document.getElementById('vista-steam').hidden = !esSteam;
        document.getElementById('miga').textContent = 'SIG / ' + (esSteam ? 'Steam' : 'Dashboard');
        document.getElementById('tituloModulo').textContent = esSteam ? 'Steam e inventario' : 'Panel principal';

        document.querySelectorAll('.sidebar-nav a[data-vista]').forEach(function (a) {
            a.classList.toggle('active', a.dataset.vista === vista && !a.hash);
        });
    }

    function irA(hash) {
        const destino = hash && document.getElementById(hash.slice(1));
        if (destino) destino.scrollIntoView();
        else window.scrollTo(0, 0);
    }

    document.querySelectorAll('a[data-vista]').forEach(function (enlace) {
        enlace.addEventListener('click', function (e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            history.pushState(null, '', enlace.href);
            mostrar(enlace.dataset.vista);
            irA(enlace.hash);
        });
    });
    window.addEventListener('popstate', function () {
        const modulo = new URLSearchParams(location.search).get('modulo');
        mostrar(modulo === 'steam' ? 'steam' : 'panel');
    });
})();
</script>
</body>
</html>