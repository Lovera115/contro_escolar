<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Iniciar sesión · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-brand">
            <img src="<?= htmlspecialchars(ASSETS . 'images/ceptri-isotipo.png', ENT_QUOTES, 'UTF-8') ?>" alt="Logotipo de CEPTRI">
            <strong>CEPTRI</strong>
            <small>Centro de Formación y Profesionalización · TRIJAEEM</small>
        </div>
        <h1>Iniciar sesión</h1>
        <p>Ingresa tus credenciales para acceder al sistema escolar.</p>
        <?php if (!empty($d->error)): ?>
            <p class="auth-error" role="alert"><?= htmlspecialchars($d->error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form class="auth-form" method="post" action="<?= htmlspecialchars(URL . 'auth/login', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label for="identifier">Usuario o correo</label>
            <input id="identifier" name="identifier" type="text" autocomplete="username" maxlength="254" required autofocus>
            <label for="password">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button type="submit">Ingresar al sistema</button>
        </form>
        <p><a href="<?= htmlspecialchars(URL . 'auth/forgot-password', ENT_QUOTES, 'UTF-8') ?>">¿Olvidaste tu contraseña?</a></p>
    </main>
</body>
</html>
