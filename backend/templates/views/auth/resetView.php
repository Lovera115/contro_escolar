<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title><?= htmlspecialchars($d->title ?? 'Crear contraseña nueva · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-brand">
            <img src="<?= htmlspecialchars(ASSETS . 'images/ceptri-isotipo.png', ENT_QUOTES, 'UTF-8') ?>" alt="Logotipo de CEPTRI">
            <strong>CEPTRI</strong>
            <small>Centro de Formación y Profesionalización · TRIJAEEM</small>
        </div>
        <?php if (!empty($d->success)): ?>
            <h1>Contraseña actualizada</h1>
            <p>Tu contraseña se cambió correctamente. Inicia sesión con la nueva contraseña.</p>
            <p><a href="<?= htmlspecialchars(URL . 'auth', ENT_QUOTES, 'UTF-8') ?>">Volver a iniciar sesión</a></p>
        <?php else: ?>
            <h1>Crear contraseña nueva</h1>
            <?php if (!empty($d->error)): ?>
                <p class="auth-error" role="alert"><?= htmlspecialchars($d->error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if (!empty($d->token)): ?>
                <form class="auth-form" method="post" action="<?= htmlspecialchars(URL . 'auth/reset-password', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($d->token, ENT_QUOTES, 'UTF-8') ?>">
                    <label for="password">Nueva contraseña (12 caracteres mínimo)</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="<?= max(12, 72 - strlen(AUTH_SALT)) ?>" required autofocus>
                    <label for="password_confirmation">Confirmar contraseña</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="<?= max(12, 72 - strlen(AUTH_SALT)) ?>" required>
                    <button type="submit">Actualizar contraseña</button>
                </form>
            <?php else: ?>
                <p><a href="<?= htmlspecialchars(URL . 'auth/forgot-password', ENT_QUOTES, 'UTF-8') ?>">Solicitar otro enlace</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
