<?php
$message = is_string($message ?? null) ? $message : null;
$messageType = ($messageType ?? '') === 'success' ? 'success' : 'error';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f1f6ff">
    <title>Lupa Kata Sandi | E-PKL</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=<?= filemtime(dirname(APP_PATH) . '/public/assets/css/app.css') ?>">
    <style>
        .forgot-page {
            position: relative;
            z-index: 1;
            display: grid;
            min-height: 100vh;
            padding: 32px 20px;
            place-items: center;
        }

        .forgot-shell {
            display: grid;
            grid-template-columns: 1fr 1fr;
            width: 100%;
            max-width: 960px;
            overflow: hidden;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 28px;
            box-shadow: var(--shadow);
        }

        .forgot-intro {
            position: relative;
            min-height: 540px;
            padding: 42px;
            overflow: hidden;
            color: #fff;
            background: var(--grad);
        }

        .forgot-intro::before,
        .forgot-intro::after {
            position: absolute;
            border: 1px solid rgba(255, 255, 255, .15);
            border-radius: 50%;
            content: "";
            pointer-events: none;
        }

        .forgot-intro::before {
            top: -125px;
            right: -65px;
            width: 210px;
            height: 210px;
        }

        .forgot-intro::after {
            bottom: -125px;
            left: -95px;
            width: 180px;
            height: 180px;
        }

        .forgot-brand {
            position: relative;
            z-index: 3;
            display: flex;
            width: fit-content;
            min-height: 42px;
            align-items: center;
            padding: 3px 7px;
            background: rgba(255, 255, 255, .96);
            border-radius: 14px;
        }

        .forgot-brand img {
            display: block;
            width: 96px;
            height: 36px;
            object-fit: cover;
            object-position: center;
        }

        .forgot-intro-copy {
            position: absolute;
            z-index: 3;
            top: 132px;
            left: 42px;
            max-width: 360px;
            text-shadow: 0 2px 12px rgba(8, 73, 156, .18);
        }

        .forgot-eyebrow {
            display: inline-block;
            margin-bottom: 16px;
            padding: 5px 12px;
            background: rgba(255, 255, 255, .14);
            border: 1px solid rgba(255, 255, 255, .35);
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .forgot-intro h1 {
            font-size: clamp(22px, 2.2vw, 30px);
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -.03em;
        }

        .forgot-vector {
            position: absolute;
            z-index: 1;
            right: 0;
            bottom: 0;
            width: 100%;
            height: 54%;
            object-fit: cover;
            object-position: center bottom;
            pointer-events: none;
            -webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .18) 8%, #000 34%, #000 100%);
            mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .18) 8%, #000 34%, #000 100%);
        }

        .forgot-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 48px;
        }

        .forgot-panel h2 {
            color: var(--text);
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -.02em;
        }

        .forgot-description {
            margin-top: 8px;
            margin-bottom: 28px;
            color: var(--muted);
        }

        .forgot-message {
            margin: 0 0 18px;
            padding: 12px 14px;
            border: 1px solid <?= $messageType === 'success' ? '#bbf7d0' : '#fecdd3' ?>;
            border-radius: 12px;
            background: <?= $messageType === 'success' ? '#f0fdf4' : '#fff1f2' ?>;
            color: <?= $messageType === 'success' ? '#166534' : '#9f1239' ?>;
            font-size: 13px;
        }

        .forgot-field {
            margin-bottom: 18px;
        }

        .forgot-field label {
            display: block;
            margin-bottom: 7px;
            font-size: 13px;
            font-weight: 700;
        }

        .forgot-input {
            width: 100%;
            min-height: 50px;
            padding: 12px 14px;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            outline: 0;
            background: #f7faff;
            color: var(--text);
            font: inherit;
            transition: border-color .2s, box-shadow .2s;
        }

        .forgot-input:focus {
            border-color: var(--blue);
            box-shadow: 0 0 0 4px rgba(22, 119, 255, .12);
        }

        .forgot-submit {
            width: 100%;
            min-height: 50px;
            margin-top: 6px;
            border: 0;
            border-radius: 12px;
            background: var(--grad);
            box-shadow: 0 10px 20px -12px rgba(11, 92, 213, .8);
            color: #fff;
            font: inherit;
            font-weight: 800;
            cursor: pointer;
            transition: transform .2s, box-shadow .2s;
        }

        .forgot-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 24px -12px rgba(11, 92, 213, .85);
        }

        .forgot-submit:focus-visible {
            outline: 3px solid rgba(22, 119, 255, .35);
            outline-offset: 3px;
        }

        .forgot-back {
            display: block;
            margin-top: 16px;
            color: var(--blue-2);
            font-size: 13px;
            font-weight: 700;
            text-align: center;
        }

        .forgot-back:hover {
            text-decoration: underline;
        }

        .forgot-footer {
            margin-top: 24px;
            color: var(--muted);
            font-size: 12px;
            text-align: center;
        }

        @media (max-width: 700px) {
            .forgot-page {
                padding: 18px 14px;
            }

            .forgot-shell {
                max-width: 480px;
                grid-template-columns: 1fr;
                border-radius: 22px;
            }

            .forgot-intro {
                min-height: 260px;
                padding: 24px;
            }

            .forgot-brand {
                min-height: 36px;
                padding: 2px 6px;
                border-radius: 10px;
            }

            .forgot-brand img {
                width: 78px;
                height: 30px;
            }

            .forgot-intro-copy {
                top: 105px;
                right: 24px;
                left: 24px;
            }

            .forgot-vector {
                height: 58%;
            }

            .forgot-panel {
                padding: 28px 24px 30px;
            }
        }

        @media (max-width: 360px) {
            .forgot-intro,
            .forgot-panel {
                padding-right: 18px;
                padding-left: 18px;
            }

            .forgot-intro-copy {
                right: 18px;
                left: 18px;
            }
        }
    </style>
</head>
<body>
<div class="bg-deco" aria-hidden="true"></div>
<main class="forgot-page">
    <div class="forgot-shell">
        <section class="forgot-intro" aria-label="Tentang E-PKL">
            <div class="forgot-brand">
                <img src="<?= e(asset('img/logo_e-pkl.png')) ?>" alt="Logo E-PKL">
            </div>
            <div class="forgot-intro-copy">
                <span class="forgot-eyebrow">PORTAL SISWA</span>
                <h1>Pulihkan<br>akses akunmu.</h1>
            </div>
            <img class="forgot-vector" src="<?= e(asset('img/login-siswa-vector.png')) ?>" alt="" aria-hidden="true">
        </section>

        <section class="forgot-panel" aria-labelledby="forgotTitle">
            <h2 id="forgotTitle">Lupa kata sandi?</h2>
            <p class="forgot-description">Masukkan email akun Siswa. Jika terdaftar, kami akan mengirim tautan untuk mengatur ulang kata sandi.</p>

            <?php if ($message !== null): ?>
                <p class="forgot-message" role="status"><?= e($message) ?></p>
            <?php endif; ?>

            <form method="post" action="<?= e(url('auth/lupaPassword')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <div class="forgot-field">
                    <label for="email">Email terdaftar</label>
                    <input
                        class="forgot-input"
                        id="email"
                        name="email"
                        type="email"
                        autocomplete="email"
                        placeholder="Masukkan email terdaftar"
                        required
                    >
                </div>
                <button class="forgot-submit" type="submit">Kirim tautan reset</button>
            </form>

            <a class="forgot-back" href="<?= e(url('login')) ?>">Kembali ke Login</a>
            <p class="forgot-footer">E-PKL</p>
        </section>
    </div>
</main>
</body>
</html>
