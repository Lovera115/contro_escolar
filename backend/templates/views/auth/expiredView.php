<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Sesión finalizada · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-page">
    <main class="session-card">
        <div class="session-mark" aria-hidden="true">↻</div>
        <span class="session-eyebrow">CEPTRI · CONTROL ESCOLAR</span>
        <?php if ($d->reason === 'other'): ?>
            <h1>La sesión se abrió en otro lugar</h1>
            <p>Por seguridad, esta sesión dejó de estar activa porque se inició sesión con esta cuenta en otro dispositivo o ventana.</p>
        <?php else: ?>
            <h1>Su sesión ha expirado por inactividad</h1>
            <p>La sesión se cerró de forma segura después de 20 minutos sin solicitudes. Vuelva a ingresar para continuar.</p>
        <?php endif; ?>
        <a class="session-action" href="<?= htmlspecialchars(URL . 'auth', ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">↻</span> Volver a ingresar</a>
        <small>Deberá iniciar sesión nuevamente para acceder a sus módulos.</small>
    </main>
</body>
</html>
