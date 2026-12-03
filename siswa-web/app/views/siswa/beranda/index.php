<section class="dashboard-hero reveal" aria-label="Beranda siswa">
    <div class="welcome-card">
        <span class="eyebrow">Dashboard Siswa</span>
        <h2>Halo, <?= e($nama) ?></h2>
        <p class="welcome-sub"><?= e($instansi) ?></p>
        <div class="hero-clock">
            <div class="clock-label">
                <span class="clock-indicator" aria-hidden="true"></span>
                <small data-clock-date>Memuat tanggal...</small>
            </div>
            <strong data-clock>--:--:-- WIB</strong>
        </div>
    </div>
    <aside class="attendance-card" aria-label="Ajakan memulai presensi">
        <div class="attendance-copy">
            <small>Awali hari PKL-mu</small>
            <h3>Yuk, mulai presensimu!</h3>
            <p>Catat kehadiranmu hari ini. Pastikan kamu berada di lokasi PKL saat melakukan presensi.</p>
        </div>
        <div class="attendance-art" aria-hidden="true">
            <svg viewBox="0 0 220 180" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="attendance-phone" x1="62" y1="22" x2="157" y2="158" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#1677FF"/>
                        <stop offset="1" stop-color="#4DB2FF"/>
                    </linearGradient>
                    <linearGradient id="attendance-check" x1="146" y1="100" x2="188" y2="142" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#34D399"/>
                        <stop offset="1" stop-color="#16A34A"/>
                    </linearGradient>
                </defs>
                <circle cx="112" cy="90" r="78" fill="#EFF6FF"/>
                <circle cx="39" cy="49" r="5" fill="#93C5FD"/>
                <circle cx="184" cy="56" r="4" fill="#BFDBFE"/>
                <path d="M32 127C49 114 60 118 72 128" stroke="#BFDBFE" stroke-width="4" stroke-linecap="round"/>
                <rect x="69" y="18" width="79" height="143" rx="20" fill="white" stroke="url(#attendance-phone)" stroke-width="5"/>
                <rect x="80" y="34" width="57" height="91" rx="11" fill="#EAF3FF"/>
                <path d="M108.5 49C99.94 49 93 55.82 93 64.23C93 75.47 108.5 91 108.5 91S124 75.47 124 64.23C124 55.82 117.06 49 108.5 49Z" fill="#1677FF"/>
                <circle cx="108.5" cy="64.5" r="5.5" fill="white"/>
                <path d="M92 106H125" stroke="#B6D4FF" stroke-width="5" stroke-linecap="round"/>
                <rect x="97" y="137" width="23" height="5" rx="2.5" fill="#D6E6FF"/>
                <circle cx="162" cy="119" r="24" fill="url(#attendance-check)" stroke="white" stroke-width="6"/>
                <path d="M152 119L159 126L173 111" stroke="white" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M177 82L181 75M190 96L198 95" stroke="#60A5FA" stroke-width="3" stroke-linecap="round"/>
            </svg>
        </div>
        <?= ui_button('Mulai Presensi', ['href' => url('presensi'), 'variant' => 'primary', 'icon' => 'presensi']) ?>
        <span class="attendance-note">Prosesnya singkat dan membantu mencatat aktivitas PKL-mu.</span>
    </aside>
</section>

<div class="section-title">Menu Utama</div>
<div class="menu-grid">
    <?php
    $menuItems = menu_items();
    unset($menuItems['profil']);
    foreach (array_keys($menuItems) as $i => $key):
    ?>
        <?= ui_menu_card($key, $i) ?>
    <?php endforeach; ?>
</div>
