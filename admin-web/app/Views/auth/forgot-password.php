<?php
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$flash = is_array($passwordResetFlash ?? null) ? $passwordResetFlash : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Pemulihan kata sandi administrator E-PKL">
    <title>Lupa Kata Sandi Admin | E-PKL</title>
    <link rel="stylesheet" href="<?= $escape($assetBaseUrl) ?>/vendor/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="<?= $escape($assetBaseUrl) ?>/css/sb-admin-2.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $escape($assetBaseUrl) ?>/css/font-montserrat.css">
    <style>
        :root {
            color-scheme: light;
            font-family: 'Montserrat', sans-serif;
            color: #223247;
            background: #e8f5ff;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            background:
                radial-gradient(ellipse at 12% 15%, rgba(212, 236, 255, .95), transparent 35%),
                linear-gradient(145deg, #e8f5ff 0%, #eaf1fc 52%, #dcecff 100%);
            font-family: 'Montserrat', sans-serif;
        }

        .forgot-stage {
            display: grid;
            min-height: 100vh;
            padding: 28px 20px;
            place-items: center;
        }

        .forgot-card {
            display: grid;
            grid-template-columns: 42% 58%;
            width: min(100%, 900px);
            min-height: 520px;
            overflow: hidden;
            background: #fff;
            border: 1px solid rgba(220, 232, 247, .9);
            border-radius: 22px;
            box-shadow: 0 20px 50px rgba(48, 86, 139, .16);
        }

        .forgot-brand-panel {
            position: relative;
            min-width: 0;
            padding: 34px;
            overflow: hidden;
            color: #fff;
            background:
                radial-gradient(circle at 90% 8%, rgba(255, 255, 255, .2), transparent 25%),
                linear-gradient(135deg, #0d58d2 0%, #1677f5 58%, #2598ff 100%);
        }

        .forgot-brand-panel::before,
        .forgot-brand-panel::after {
            position: absolute;
            border: 1px solid rgba(255, 255, 255, .14);
            border-radius: 50%;
            content: "";
            pointer-events: none;
        }

        .forgot-brand-panel::before {
            top: -110px;
            right: -52px;
            width: 230px;
            height: 230px;
        }

        .forgot-brand-panel::after {
            bottom: -155px;
            left: -74px;
            width: 250px;
            height: 250px;
        }

        .forgot-logo-wrap {
            position: relative;
            z-index: 2;
            display: inline-flex;
            min-height: 36px;
            align-items: center;
            padding: 2px 6px;
            background: rgba(255, 255, 255, .96);
            border-radius: 12px;
        }

        .forgot-logo {
            display: block;
            width: 78px;
            height: 30px;
            object-fit: cover;
            object-position: center;
        }

        .forgot-brand-copy {
            position: relative;
            z-index: 2;
            max-width: 360px;
            margin-top: 40px;
        }

        .forgot-portal-label {
            display: inline-flex;
            padding: 5px 12px;
            color: #fff;
            background: rgba(255, 255, 255, .14);
            border: 1px solid rgba(255, 255, 255, .35);
            border-radius: 999px;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .04em;
        }

        .forgot-brand-heading {
            margin: 16px 0 0;
            color: #fff;
            font-size: clamp(1.3rem, 2.2vw, 1.8rem);
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -.03em;
        }

        .forgot-brand-description {
            max-width: 300px;
            margin: 12px 0 0;
            color: rgba(255, 255, 255, .8);
            font-size: .78rem;
            line-height: 1.65;
        }

        .forgot-vector {
            position: absolute;
            z-index: 1;
            right: -3%;
            bottom: -2%;
            width: 106%;
            height: 54%;
            object-fit: cover;
            object-position: center bottom;
            pointer-events: none;
            -webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .18) 8%, #000 34%, #000 100%);
            mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .18) 8%, #000 34%, #000 100%);
        }

        .forgot-form-panel {
            display: flex;
            min-width: 0;
            align-items: center;
            justify-content: center;
            padding: 48px;
        }

        .forgot-form-content {
            width: 100%;
            max-width: 390px;
        }

        .forgot-icon {
            display: grid;
            width: 48px;
            height: 48px;
            margin-bottom: 20px;
            color: #1768d2;
            background: #eef5ff;
            border: 1px solid #dceaff;
            border-radius: 14px;
            font-size: 1.1rem;
            place-items: center;
        }

        .forgot-title {
            margin: 0 0 8px;
            color: #223247;
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -.025em;
        }

        .forgot-subtitle {
            margin: 0 0 24px;
            color: #778394;
            font-size: .79rem;
            line-height: 1.65;
        }

        .forgot-alert {
            margin-bottom: 18px;
            padding: 11px 13px;
            border-radius: 9px;
            font-size: .76rem;
            line-height: 1.5;
        }

        .forgot-field label {
            display: block;
            margin-bottom: 7px;
            color: #334155;
            font-size: .76rem;
            font-weight: 700;
        }

        .forgot-input-group {
            display: flex;
            min-height: 48px;
            align-items: center;
            padding: 0 13px;
            color: #8997a8;
            background: #f4f8ff;
            border: 1px solid #dce8f8;
            border-radius: 10px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .forgot-input-group:focus-within {
            border-color: #80b5ff;
            box-shadow: 0 0 0 3px rgba(22, 119, 255, .12);
        }

        .forgot-input-group i {
            flex: 0 0 auto;
            width: 18px;
            font-size: .85rem;
        }

        .forgot-input-group input {
            width: 100%;
            min-width: 0;
            height: 46px;
            padding: 0 9px;
            color: #334155;
            background: transparent;
            border: 0;
            outline: 0;
            font-family: inherit;
            font-size: .8rem;
        }

        .forgot-input-group input::placeholder {
            color: #8a9ab0;
        }

        .forgot-submit {
            display: flex;
            width: 100%;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            gap: 9px;
            margin-top: 18px;
            color: #fff;
            background: linear-gradient(105deg, #0d58d2 0%, #1677f5 58%, #38a0ff 100%);
            border: 0;
            border-radius: 10px;
            box-shadow: 0 10px 20px -12px rgba(11, 92, 213, .8);
            font-family: inherit;
            font-size: .8rem;
            font-weight: 800;
            cursor: pointer;
            transition: background .15s ease, box-shadow .15s ease;
        }

        .forgot-submit:hover,
        .forgot-submit:focus-visible {
            background: linear-gradient(105deg, #0b4fbf 0%, #126be0 58%, #278eea 100%);
            box-shadow: 0 14px 24px -12px rgba(11, 92, 213, .85);
        }

        .forgot-back {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 20px;
            color: #1768d2;
            font-size: .76rem;
            font-weight: 700;
            text-decoration: none;
        }

        .forgot-back:hover {
            color: #075b97;
            text-decoration: underline;
        }

        .forgot-footer {
            margin: 22px 0 0;
            color: #8a9ab0;
            font-size: .7rem;
            text-align: center;
        }

        @media (max-width: 700px) {
            .forgot-stage {
                padding: 18px 14px;
            }

            .forgot-card {
                grid-template-columns: 1fr;
                width: min(100%, 480px);
                min-height: 0;
                border-radius: 20px;
            }

            .forgot-brand-panel {
                min-height: 255px;
                padding: 24px;
            }

            .forgot-brand-copy {
                margin-top: 23px;
            }

            .forgot-brand-heading {
                font-size: 1.35rem;
            }

            .forgot-brand-description {
                max-width: 260px;
                font-size: .72rem;
            }

            .forgot-vector {
                right: -10%;
                width: 85%;
                height: 65%;
            }

            .forgot-form-panel {
                padding: 30px 26px;
            }
        }

        @media (max-width: 380px) {
            .forgot-stage {
                padding: 12px 9px;
            }

            .forgot-brand-panel {
                min-height: 230px;
                padding: 20px;
            }

            .forgot-form-panel {
                padding: 26px 20px;
            }
        }
    </style>
</head>
<body>
    <main class="forgot-stage">
        <section class="forgot-card" aria-label="Pemulihan kata sandi Admin E-PKL">
            <aside class="forgot-brand-panel">
                <div class="forgot-logo-wrap">
                    <img
                        class="forgot-logo"
                        src="<?= $escape($assetBaseUrl) ?>/img/logo_e-pkl.png"
                        alt="Logo E-PKL"
                    >
                </div>
                <div class="forgot-brand-copy">
                    <span class="forgot-portal-label">PORTAL ADMIN</span>
                    <h2 class="forgot-brand-heading">Pulihkan akses,<br>lanjutkan pekerjaan</h2>
                    <p class="forgot-brand-description">Atur ulang kata sandi dengan aman untuk kembali mengelola E-PKL.</p>
                </div>
                <img
                    class="forgot-vector"
                    src="<?= $escape($assetBaseUrl) ?>/img/login-admin-vector.png"
                    alt=""
                    aria-hidden="true"
                >
            </aside>

            <section class="forgot-form-panel">
                <div class="forgot-form-content">
                    <div class="forgot-icon" aria-hidden="true">
                        <i class="fas fa-key"></i>
                    </div>
                    <h1 class="forgot-title">Lupa kata sandi?</h1>
                    <p class="forgot-subtitle">Masukkan email akun Admin. Jika terdaftar, kami akan mengirim tautan untuk mengatur ulang kata sandi.</p>

                    <?php if ($flash): ?>
                        <div class="forgot-alert alert alert-<?= ($flash['type'] ?? '') === 'success' ? 'success' : 'danger' ?>" role="status">
                            <?= $escape($flash['message'] ?? '') ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= $escape($routerUrl) ?>?page=forgot-password">
                        <input type="hidden" name="action" value="request-password-reset">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <div class="forgot-field">
                            <label for="email">Email terdaftar</label>
                            <div class="forgot-input-group">
                                <i class="far fa-envelope" aria-hidden="true"></i>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    placeholder="Masukkan email terdaftar"
                                    autocomplete="email"
                                    required
                                >
                            </div>
                        </div>
                        <button class="forgot-submit" type="submit">
                            Kirim tautan reset
                            <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </button>
                    </form>

                    <p class="text-center mb-0">
                        <a class="forgot-back" href="<?= $escape($routerUrl) ?>?page=login">
                            <i class="fas fa-arrow-left" aria-hidden="true"></i>
                            Kembali ke Login
                        </a>
                    </p>
                    <p class="forgot-footer">E-PKL</p>
                </div>
            </section>
        </section>
    </main>
</body>
</html>
