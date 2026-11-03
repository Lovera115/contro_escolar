<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Sesión finalizada · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        :root { font-family: system-ui, sans-serif; color: #0f172a; background: #f1f5f9; }
        * { box-sizing: border-box; }
        body { display: grid; min-height: 100vh; margin: 0; place-items: center; padding: 1rem; }
        main { width: min(100%, 30rem); padding: 2.25rem; border: 1px solid #dbe4ef; border-radius: 1rem; background: #fff; box-shadow: 0 20px 55px rgb(15 23 42 / 10%); text-align: center; }
        .mark { display: grid; width: 3.75rem; height: 3.75rem; margin: 0 auto 1.2rem; place-items: center; border-radius: 1rem; background: #eff6ff; color: #1e3a8a; font-size: 1.75rem; }
        .eyebrow { color: #64748b; font-size: .72rem; font-weight: 800; letter-spacing: .12em; }
        h1 { margin: .5rem 0; color: #1e3a8a; font-size: 1.5rem; }
        p { margin: .5rem 0 1.5rem; color: #475569; line-height: 1.6; }
        a { display: inline-flex; min-height: 2.9rem; align-items: center; justify-content: center; gap: .5rem; padding: .7rem 1.15rem; border-radius: .55rem; background: #1e3a8a; color: #fff; font-weight: 700; text-decoration: none; }
        a:hover, a:focus-visible { background: #1e40af; }
        small { display: block; margin-top: 1.25rem; color: #64748b; }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">↻</div>
        <span class="eyebrow">CEPTRI · CONTROL ESCOLAR</span>
        <?php if ($d->reason === 'other'): ?>
            <h1>La sesión se abrió en otro lugar</h1>
            <p>Por seguridad, esta sesión dejó de estar activa porque se inició sesión con esta cuenta en otro dispositivo o ventana.</p>
        <?php else: ?>
            <h1>Su sesión ha expirado por inactividad</h1>
            <p>La sesión se cerró de forma segura después de 20 minutos sin solicitudes. Vuelva a ingresar para continuar.</p>
        <?php endif; ?>
        <a href="<?= htmlspecialchars(URL . 'auth', ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">↻</span> Volver a ingresar</a>
        <small>Deberá iniciar sesión nuevamente para acceder a sus módulos.</small>
    </main>
</body>
</html>
