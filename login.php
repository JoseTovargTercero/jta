<!DOCTYPE html>
<html lang="es">

<head>
    <?php $auth_base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/'; ?>
    <base href="<?php echo htmlspecialchars($auth_base, ENT_QUOTES); ?>">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Iniciar sesión — JTA</title>
    <meta name="description" content="Panel de administración de JTA. Gestiona ventas, productos y pedidos de la tienda.">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="iseller_store/assets/img/brand/favicon-jta.png" type="image/png">

    <style>
        @font-face {
            font-family: 'Klyra';
            src: url('publico/build/fonts/jta/klyra.otf') format('opentype');
            font-weight: 400;
            font-display: swap;
        }

        @font-face {
            font-family: 'Poppins JTA';
            src: url('publico/build/fonts/jta/Poppins-Medium.otf') format('opentype');
            font-weight: 500;
            font-display: swap;
        }

        @font-face {
            font-family: 'Poppins JTA';
            src: url('publico/build/fonts/jta/Poppins-Bold.ttf') format('truetype');
            font-weight: 700;
            font-display: swap;
        }

        :root {
            --jta-red: #A30A12;
            --jta-red-deep: #7B070D;
            --jta-gold: #C79838;
            --jta-cream: #FAF6ED;
            --jta-ink: #241A15;
            --jta-ink-soft: #6A5A4C;
            --jta-line: #E7DFD2;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            min-height: 100%;
        }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px 18px;
            background:
                radial-gradient(900px 420px at 50% -10%, rgba(199, 152, 56, .14), transparent 60%),
                var(--jta-cream);
            color: var(--jta-ink);
            font-family: 'Poppins JTA', system-ui, -apple-system, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            background: #FFFFFF;
            border: 1px solid var(--jta-line);
            border-radius: 18px;
            padding: 40px 36px 28px;
            box-shadow: 0 22px 60px -30px rgba(36, 26, 21, .35);
        }

        .login-logo {
            display: block;
            width: 196px;
            max-width: 100%;
            height: auto;
            margin: 0 auto 26px;
        }

        .login-title {
            margin: 0 0 6px;
            font-family: 'Klyra', Georgia, serif;
            font-size: 1.65rem;
            font-weight: 400;
            line-height: 1.15;
            color: var(--jta-ink);
            text-align: center;
        }

        .login-subtitle {
            margin: 0 0 30px;
            font-size: .875rem;
            line-height: 1.6;
            color: var(--jta-ink-soft);
            text-align: center;
        }

        .field {
            margin-bottom: 18px;
        }

        .field label {
            display: block;
            margin-bottom: 7px;
            font-size: .8rem;
            font-weight: 700;
            color: var(--jta-ink-soft);
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            background: #FFFFFF;
            border: 1px solid var(--jta-line);
            border-radius: 10px;
            color: var(--jta-ink);
            font-family: inherit;
            font-size: .9rem;
            outline: none;
            transition: border-color .18s ease, box-shadow .18s ease;
        }

        .input-wrap input::placeholder {
            color: #A29384;
        }

        .input-wrap input:focus {
            border-color: var(--jta-red);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, .10);
        }

        .input-wrap input[type="password"],
        .input-wrap input.has-toggle {
            padding-right: 46px;
        }

        .toggle-pass {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            padding: 0;
            background: transparent;
            border: 0;
            border-radius: 8px;
            color: var(--jta-ink-soft);
            cursor: pointer;
        }

        .toggle-pass:hover {
            background: var(--jta-cream);
            color: var(--jta-red);
        }

        .toggle-pass svg {
            width: 17px;
            height: 17px;
        }

        .btn-login {
            width: 100%;
            height: 46px;
            margin-top: 6px;
            background: var(--jta-red);
            border: 1px solid var(--jta-red);
            border-radius: 10px;
            color: #FFFFFF;
            font-family: inherit;
            font-size: .92rem;
            font-weight: 700;
            cursor: pointer;
            transition: background .18s ease, transform .12s ease;
        }

        .btn-login:hover {
            background: var(--jta-red-deep);
        }

        .btn-login:active {
            transform: scale(.995);
        }

        .btn-login:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        #form-message-warning {
            display: none;
            margin-top: 14px;
            padding: 10px 13px;
            background: #FBECEA;
            border: 1px solid #F3CFCB;
            border-radius: 10px;
            color: #B3261E;
            font-size: .8rem;
        }

        #form-message-warning:not(:empty) {
            display: block;
        }

        .store-link {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--jta-line);
            color: var(--jta-ink-soft);
            font-size: .82rem;
            font-weight: 600;
            text-decoration: none;
            transition: color .18s ease;
        }

        .store-link:hover {
            color: var(--jta-red);
        }

        .store-link svg {
            width: 14px;
            height: 14px;
        }

        .login-footer {
            margin-top: 18px;
            text-align: center;
            color: #A29384;
            font-size: .7rem;
            line-height: 1.5;
        }

        @media (max-width: 480px) {
            body {
                padding: 16px 12px;
            }

            .login-card {
                padding: 32px 22px 22px;
                border-radius: 16px;
            }

            .login-logo {
                width: 170px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            * {
                transition: none !important;
            }
        }
    </style>
</head>

<body>
    <main class="login-card">
        <img class="login-logo" src="iseller_store/assets/img/brand/jta-logo-sin-tagline.png" alt="JTA" width="196" height="88" decoding="async">

        <h1 class="login-title">Panel de administración</h1>
        <p class="login-subtitle">Ingresa para gestionar tus ventas, productos y pedidos.</p>

        <form name="data_form" novalidate>
            <div class="field">
                <label for="login">Usuario</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="login"
                        name="login"
                        placeholder="Tu usuario"
                        autocomplete="username"
                        required>
                </div>
            </div>

            <div class="field">
                <label for="password">Contraseña</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="••••••••"
                        autocomplete="current-password"
                        required>
                    <button type="button" class="toggle-pass" id="togglePass" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                        <svg id="iconEye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login" id="submitBtn">Iniciar sesión</button>
        </form>

        <div id="form-message-warning"></div>

        <a class="store-link" href="jta">
            Ver tienda online
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
        </a>

        <div class="login-footer">
            © <?php echo date('Y'); ?> JTA · Jinaijtjati
        </div>
    </main>

    <script defer src="publico/assets/sweetalert2.all.min.js"></script>
    <script defer src="publico/build/js/login.js"></script>

    <script>
        document.getElementById('togglePass').addEventListener('click', function() {
            const inp = document.getElementById('password');
            const show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            this.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
            document.getElementById('iconEye').innerHTML = show ?
                '<path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>' :
                '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
        });
    </script>
</body>

</html>
