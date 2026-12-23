<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Recuperar contraseña · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-brand">
            <img src="<?= htmlspecialchars(ASSETS . 'images/ceptri-isotipo.png', ENT_QUOTES, 'UTF-8') ?>" alt="Logotipo de CEPTRI">
            <strong>CEPTRI</strong>
            <small>Centro de Formación y Profesionalización · TRIJAEEM</small>
        </div>
        <h1>Recuperar contraseña</h1>
        <p>Escribe el correo electrónico asociado a tu cuenta. Te enviaremos un enlace si está registrado.</p>
        <?php if (!empty($d->notice)): ?>
            <p role="status"><?= htmlspecialchars($d->notice, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form class="auth-form" method="post" action="<?= htmlspecialchars(URL . 'auth/request-password-reset', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required autofocus>
            <button type="submit">Enviar enlace de recuperación</button>
        </form>
        <p><a href="<?= htmlspecialchars(URL . 'auth', ENT_QUOTES, 'UTF-8') ?>">Volver a iniciar sesión</a></p>
    </main>
</body>
</html>
