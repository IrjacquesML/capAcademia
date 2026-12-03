<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#1f3083">
<meta name="color-scheme" content="light">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ app(\App\Support\PlatformSettings::class)->name() }}">
<meta name="format-detection" content="telephone=no">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="icon" href="{{ app(\App\Support\PlatformSettings::class)->logoUrl() }}">
<link rel="apple-touch-icon" href="{{ app(\App\Support\PlatformSettings::class)->logoUrl() }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
    // Système visuel CapAcademia : bleu institutionnel HEC-KIN (« indigo » remappé) et or académique.
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
                },
                colors: {
                    indigo: {
                        50: '#eef3ff', 100: '#dce5ff', 200: '#bfcffd', 300: '#93acf7', 400: '#6283ee',
                        500: '#3e61e2', 600: '#2b47c6', 700: '#2338a0', 800: '#1f3083', 900: '#1d2b67', 950: '#121a3f',
                    },
                    gold: {
                        50: '#fffaeb', 100: '#fff1c6', 200: '#ffe288', 300: '#fdcd4a', 400: '#f8b821',
                        500: '#e89a0b', 600: '#c67506', 700: '#9d5309', 800: '#81420f', 900: '#6c3710',
                    },
                },
                borderColor: { DEFAULT: '#e2e7f0' },
                boxShadow: {
                    card: '0 1px 2px rgba(16, 24, 64, .04), 0 2px 6px rgba(16, 24, 64, .05)',
                    lift: '0 8px 24px -8px rgba(31, 48, 131, .25)',
                },
            },
        },
    };
</script>
<style>
    html { -webkit-text-size-adjust: 100%; }
    /* Une case de grille ne s'élargit jamais au-delà de sa colonne (sinon un titre long sur une seule ligne
       pousse la carte hors de l'écran du téléphone). */
    .grid > * { min-width: 0; }
    /* Carte de cours : toute la carte ouvre le cours. Retour visuel net au survol, à l'appui (doigt) et au clavier. */
    .course-card { cursor: pointer; -webkit-tap-highlight-color: transparent; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
    .course-card:hover { transform: translateY(-2px); border-color: #93acf7; box-shadow: 0 8px 24px -8px rgba(31, 48, 131, .25); }
    .course-card:active { transform: scale(.98); border-color: #6283ee; }
    .course-card:focus-visible { outline: 3px solid #6283ee; outline-offset: 2px; }
    @media (prefers-reduced-motion: reduce) { .course-card, .course-card:hover, .course-card:active { transform: none; } }
    /* Cibles tactiles des sommaires et liens de retour : au moins ~40 px de haut sur téléphone. */
    @media (max-width: 639px) {
        .toc-link { padding-top: .55rem !important; padding-bottom: .55rem !important; }
        .back-link { display: inline-flex; min-height: 2.5rem; align-items: center; }
        .admin-action { display: inline-flex; min-height: 2.5rem; align-items: center; padding: 0 .8rem; border: 1px solid #dce5ff;
            border-radius: .6rem; background: #fff; text-decoration: none !important; }
        .admin-action-danger { border-color: #fecaca; }
    }
    body { font-family: "Plus Jakarta Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    ::selection { background: #dce5ff; color: #121a3f; }
    :where(h1, h2, h3) { letter-spacing: -0.015em; }
    :where(h1) { color: #121a3f; }

    /* Titres fluides : grandissent avec l'écran sans saut brusque aux points de rupture. */
    main h1.text-2xl { font-size: clamp(1.5rem, 1.1rem + 1.6vw, 1.875rem); line-height: 1.2; }
    main h2.text-2xl { font-size: clamp(1.3rem, 1rem + 1.2vw, 1.5rem); line-height: 1.25; }
    /* Médias : jamais plus larges que leur conteneur. */
    main img, main video { max-width: 100%; height: auto; }
    main iframe { max-width: 100%; }

    /* Fond de l'application : léger halo bleu en haut de page. */
    body.app-shell {
        background:
            radial-gradient(900px 320px at 0% 0%, rgba(43, 71, 198, .07), transparent 70%),
            radial-gradient(700px 260px at 100% 0%, rgba(248, 184, 33, .06), transparent 70%),
            #f5f7fb;
    }

    /* Champs de formulaire homogènes. */
    input:not([type="checkbox"]):not([type="radio"]):not([type="file"]):not([type="hidden"]),
    select, textarea {
        border-color: #d5dbe7;
        background-color: #fff;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    input:not([type="checkbox"]):not([type="radio"]):not([type="file"]):focus,
    select:focus, textarea:focus {
        outline: none;
        border-color: #3e61e2;
        box-shadow: 0 0 0 4px rgba(62, 97, 226, .15);
    }
    input[type="checkbox"], input[type="radio"] { accent-color: #2b47c6; }
    label:has(> input[type="radio"]:checked) { border-color: #93acf7; background: #eef3ff; }
    label:has(> input[type="radio"]) { cursor: pointer; transition: background-color .15s ease, border-color .15s ease; }
    label:has(> input[type="radio"]):hover { border-color: #bfcffd; }

    /* Interactions douces. */
    a, button, summary { transition: color .15s ease, background-color .15s ease, border-color .15s ease, box-shadow .15s ease, transform .15s ease; }
    button:disabled { cursor: not-allowed; }
    :focus-visible { outline: 2px solid #3e61e2; outline-offset: 2px; }

    /* Cartes : ombre légère partout, élévation au survol des cartes cliquables. */
    main .bg-white.border:is(.rounded-xl, .rounded-2xl) { box-shadow: 0 1px 2px rgba(16, 24, 64, .04), 0 2px 6px rgba(16, 24, 64, .04); }
    main a.bg-white.border:is(.rounded-xl, .rounded-2xl):hover { box-shadow: 0 10px 28px -12px rgba(31, 48, 131, .28); transform: translateY(-1px); }

    /* Barres de défilement discrètes. */
    .app-main::-webkit-scrollbar, .admin-main::-webkit-scrollbar { width: 10px; }
    .app-main::-webkit-scrollbar-thumb, .admin-main::-webkit-scrollbar-thumb { background: #cfd6e4; border-radius: 999px; border: 3px solid #f5f7fb; }
    body { overflow-x: hidden; }
    input, select, textarea { font-size: 16px; }
    button, a, summary, [role="button"] { -webkit-tap-highlight-color: transparent; }
    body.app-shell {
        display: flex;
        flex-direction: column;
        height: 100vh;
        height: 100dvh;
        overflow: hidden;
    }
    .app-main,
    .admin-main {
        flex: 1 1 auto;
        min-height: 0;
        overflow-x: hidden;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior-y: contain;
        scroll-padding-bottom: 1.5rem;
    }
    .tabbar { flex-shrink: 0; }
    details summary { list-style: none; }
    details summary::-webkit-details-marker { display: none; }
    .course-description p { margin: .5rem 0; }
    .course-description h3 { margin: .8rem 0 .35rem; font-size: 1.25rem; font-weight: 700; }
    .course-description h4 { margin: .7rem 0 .3rem; font-size: 1.125rem; font-weight: 700; }
    .course-description h5, .course-description h6 { margin: .6rem 0 .25rem; font-weight: 700; }
    .course-description ul { list-style: disc; padding-left: 1.5rem; }
    .course-description ol { list-style: decimal; padding-left: 1.5rem; }
    .course-description table { width: 100%; border-collapse: collapse; }
    .course-description td, .course-description th { border: 1px solid #cbd5e1; padding: .35rem; }
    .course-description img { max-width: 100%; height: auto; }
    .course-description blockquote { border-left: 3px solid #cbd5e1; margin: .75rem 0; padding-left: 1rem; }
    .course-description hr { margin: 1rem 0; border-top: 1px solid #cbd5e1; }
</style>
