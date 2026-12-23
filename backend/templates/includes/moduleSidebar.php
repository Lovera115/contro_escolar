<?php
$activeModule = $d->controller === 'admin'
    ? match ($d->method) {
        'users' => 'users',
        'roles' => 'roles',
        default => 'admin',
    }
    : ($d->controller === 'finance' && $d->method === 'reports'
        ? 'finance-reports'
        : ($d->controller === 'students' && $d->method === 'register'
            ? 'students-register'
            : ($d->controller === 'portal' ? 'portal' : $d->controller)));
$homePath = $d->moduleAccess->admin
    ? 'admin'
    : ($d->moduleAccess->academic
        ? 'academic'
        : ($d->moduleAccess->students
            ? 'students'
            : ($d->moduleAccess->records
                ? 'records'
                : ($d->moduleAccess->finance
                    ? 'finance'
                    : ($d->moduleAccess->teacher
                        ? 'teacher'
                        : 'portal')))));
?>
<script>
(() => {
    const layout = document.currentScript?.parentElement;
    const storageKey = <?= json_encode('ceptri-sidebar-' . (int) $d->user->id, JSON_UNESCAPED_SLASHES) ?>;
    try {
        layout?.classList.toggle('sidebar-collapsed', window.localStorage.getItem(storageKey) === 'collapsed');
    } catch (error) {
        console.warn('No se pudo recuperar la preferencia del menú lateral.', error);
    }
    layout?.classList.add('sidebar-ready');
})();
</script>
<aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal"
       data-sidebar-storage-key="<?= htmlspecialchars('ceptri-sidebar-' . (int) $d->user->id, ENT_QUOTES, 'UTF-8') ?>">
    <div class="sidebar-topbar">
        <a class="sidebar-brand" href="<?= htmlspecialchars(URL . $homePath, ENT_QUOTES, 'UTF-8') ?>" aria-label="CEPTRI, ir al inicio" title="Inicio CEPTRI">
            <img class="sidebar-brand-logo" src="<?= htmlspecialchars(ASSETS . 'images/ceptri-isotipo.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
            <span><strong>CEPTRI</strong><small>Control escolar</small></span>
        </a>
        <button class="sidebar-toggle" id="sidebar-toggle" type="button" aria-expanded="true" aria-controls="app-sidebar" aria-label="Contraer menú" title="Contraer menú">
            <span class="sidebar-toggle-icon" aria-hidden="true">‹</span>
            <span class="sidebar-toggle-label">Contraer menú</span>
        </button>
    </div>
    <div class="sidebar-user">
        <span class="sidebar-user-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($d->user->nombre_completo, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
        <span><strong><?= htmlspecialchars($d->user->nombre_completo, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($d->user->role_slug === 'control-escolar' ? 'Control Escolar' : ucfirst(str_replace('-', ' ', $d->user->role_slug)), ENT_QUOTES, 'UTF-8') ?></small></span>
    </div>
    <nav class="sidebar-nav">
        <span class="sidebar-section-label">MÓDULOS</span>
        <?php if ($d->moduleAccess->admin): ?>
            <a class="sidebar-link <?= $activeModule === 'admin' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'admin', ENT_QUOTES, 'UTF-8') ?>" aria-label="Resumen" title="Resumen" <?= $activeModule === 'admin' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">⌂</span><span>Resumen</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->students): ?>
            <a class="sidebar-link <?= $activeModule === 'students' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'students', ENT_QUOTES, 'UTF-8') ?>" aria-label="Padrón de alumnos" title="Padrón de alumnos" <?= $activeModule === 'students' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">01</span><span>Padrón de alumnos</span>
            </a>
            <a class="sidebar-link <?= $activeModule === 'students-register' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'students/register', ENT_QUOTES, 'UTF-8') ?>" aria-label="Registrar alumno" title="Registrar alumno" <?= $activeModule === 'students-register' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">＋</span><span>Registrar alumno</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->academic): ?>
            <a class="sidebar-link <?= $activeModule === 'academic' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'academic', ENT_QUOTES, 'UTF-8') ?>" aria-label="Grupos y asignaciones" title="Grupos y asignaciones" <?= $activeModule === 'academic' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">02</span><span>Grupos y asignaciones</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->records): ?>
            <a class="sidebar-link <?= $activeModule === 'records' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'records', ENT_QUOTES, 'UTF-8') ?>" aria-label="Revisión de expedientes" title="Revisión de expedientes" <?= $activeModule === 'records' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">03</span><span>Revisión de expedientes</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->finance): ?>
            <a class="sidebar-link <?= $activeModule === 'finance' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'finance', ENT_QUOTES, 'UTF-8') ?>" aria-label="Finanzas" title="Finanzas" <?= $activeModule === 'finance' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">04</span><span>Finanzas</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->financeReports): ?>
            <a class="sidebar-link <?= $activeModule === 'finance-reports' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'finance/reports', ENT_QUOTES, 'UTF-8') ?>" aria-label="Reportes financieros" title="Reportes financieros" <?= $activeModule === 'finance-reports' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">05</span><span>Reportes financieros</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->teacher): ?>
            <a class="sidebar-link <?= $activeModule === 'teacher' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'teacher', ENT_QUOTES, 'UTF-8') ?>" aria-label="Portal docente" title="Portal docente" <?= $activeModule === 'teacher' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">06</span><span>Portal docente</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->portal): ?>
            <a class="sidebar-link <?= $activeModule === 'portal' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'portal', ENT_QUOTES, 'UTF-8') ?>" aria-label="Portal del alumno" title="Portal del alumno" <?= $activeModule === 'portal' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">07</span><span>Portal del alumno</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->acts): ?>
            <a class="sidebar-link <?= $activeModule === 'acts' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'acts', ENT_QUOTES, 'UTF-8') ?>" aria-label="Revisión de actas" title="Revisión de actas" <?= $activeModule === 'acts' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">08</span><span>Revisión de actas</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->users): ?>
            <span class="sidebar-section-label sidebar-admin-label">ADMINISTRACIÓN</span>
            <a class="sidebar-link <?= $activeModule === 'users' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'admin/users', ENT_QUOTES, 'UTF-8') ?>" aria-label="Usuarios y cuentas" title="Usuarios y cuentas" <?= $activeModule === 'users' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">08</span><span>Usuarios y cuentas</span>
            </a>
        <?php endif; ?>
        <?php if ($d->moduleAccess->roles): ?>
            <a class="sidebar-link <?= $activeModule === 'roles' ? 'sidebar-link-active' : '' ?>" href="<?= htmlspecialchars(URL . 'admin/roles', ENT_QUOTES, 'UTF-8') ?>" aria-label="Roles y permisos" title="Roles y permisos" <?= $activeModule === 'roles' ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-link-icon" aria-hidden="true">09</span><span>Roles y permisos</span>
            </a>
        <?php endif; ?>
    </nav>
    <div class="sidebar-footer">
        <span>CEPTRI · Bee Framework</span>
    </div>
</aside>
<script>
(() => {
    const sidebar = document.getElementById('app-sidebar');
    const layout = sidebar?.closest('.app-layout');
    const toggle = document.getElementById('sidebar-toggle');
    const storageKey = sidebar?.dataset.sidebarStorageKey;
    if (sidebar && layout && toggle && storageKey) {
        const setCollapsed = (collapsed) => {
            layout.classList.toggle('sidebar-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', String(!collapsed));
            const label = collapsed ? 'Abrir menú' : 'Contraer menú';
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
            const text = toggle.querySelector('.sidebar-toggle-label');
            if (text) {
                text.textContent = label;
            }
            const icon = toggle.querySelector('.sidebar-toggle-icon');
            if (icon) {
                icon.textContent = collapsed ? '›' : '‹';
            }
        };
        setCollapsed(layout.classList.contains('sidebar-collapsed'));
        toggle.addEventListener('click', () => {
            const collapsed = !layout.classList.contains('sidebar-collapsed');
            setCollapsed(collapsed);
            try {
                window.localStorage.setItem(storageKey, collapsed ? 'collapsed' : 'expanded');
            } catch (error) {
                console.warn('No se pudo guardar la preferencia del menú lateral.', error);
            }
        });
    }

    const idleTimeout = 20 * 60 * 1000;
    let lastActivity = <?= (int) ($_SESSION['ceptri_last_activity'] ?? time()) ?> * 1000;
    const expiredUrl = <?= json_encode(URL . 'auth/expired?reason=inactive', JSON_UNESCAPED_SLASHES) ?>;
    let timeoutHandle;
    const scheduleExpiration = () => {
        window.clearTimeout(timeoutHandle);
        const remaining = Math.max(0, lastActivity + idleTimeout - Date.now());
        timeoutHandle = window.setTimeout(() => window.location.replace(expiredUrl), remaining);
    };
    const originalFetch = window.fetch.bind(window);
    window.fetch = (...args) => {
        const requestUrl = args[0] instanceof Request ? args[0].url : String(args[0]);
        if (new URL(requestUrl, window.location.href).origin === window.location.origin) {
            lastActivity = Date.now();
            scheduleExpiration();
        }
        return originalFetch(...args);
    };
    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement &&
            new URL(event.target.action, window.location.href).origin === window.location.origin) {
            lastActivity = Date.now();
            scheduleExpiration();
        }
    }, true);
    scheduleExpiration();
})();
</script>
