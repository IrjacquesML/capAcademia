@props(['html'])

@once
    <style>
        /* Contenu de cours : lisible sur ordinateur ET sur téléphone, en respectant la mise en forme
           d'origine (gras, italique, couleurs lisibles, alignements, titres, listes, tableaux). */
        .chapter-body {
            color: #1e2540;
            font-size: 1rem;
            line-height: 1.75;
            /* Texte JUSTIFIÉ sur tous les écrans ; la césure (lang="fr") évite les grands blancs sur téléphone. */
            text-align: justify;
            text-justify: inter-word;
            overflow-wrap: break-word;
            word-break: normal;
            hyphens: auto;
            -webkit-hyphens: auto;
            hyphenate-limit-chars: 6 3 2;
        }
        /* Titres, tableaux et légendes restent alignés à gauche (un alignement choisi dans Word, ex. centré, est conservé). */
        .chapter-body :is(h1, h2, h3, h4, h5, h6, th, td, caption, figcaption) { text-align: start; hyphens: manual; }
        @media (min-width: 640px) { .chapter-body { font-size: 1.0625rem; } }
        /* Longueur de ligne confortable (≈ 75 caractères) sur grand écran. */
        .chapter-body > :not(.table-scroll):not(img) { max-width: 46rem; margin-inline: auto; }
        .chapter-body > *:first-child { margin-top: 0; }
        .chapter-body > *:last-child { margin-bottom: 0; }
        .chapter-body p { margin: 0.8em 0; }
        .chapter-body h2 { font-size: 1.35rem; font-weight: 800; color: #121a3f; margin: 1.6em 0 0.6em; padding-bottom: .35em; border-bottom: 2px solid #eef3ff; letter-spacing: -0.01em; line-height: 1.3; }
        .chapter-body h3 { font-size: 1.2rem; font-weight: 750; color: #1f3083; margin: 1.5em 0 0.5em; line-height: 1.35; }
        .chapter-body h4 { font-size: 1.07rem; font-weight: 700; color: #26357a; margin: 1.3em 0 0.4em; line-height: 1.4; }
        .chapter-body h5, .chapter-body h6 { font-size: 1rem; font-weight: 650; margin: 1.1em 0 0.35em; }
        .chapter-body h3, .chapter-body h4, .chapter-body h5, .chapter-body h6 { scroll-margin-top: 5.5rem; }
        .chapter-body ul { list-style: disc; padding-left: 1.4rem; margin: 0.7em 0; }
        .chapter-body ol { list-style: decimal; padding-left: 1.6rem; margin: 0.7em 0; }
        .chapter-body ol[type="a"] { list-style: lower-alpha; }
        .chapter-body ol[type="A"] { list-style: upper-alpha; }
        .chapter-body ol[type="i"] { list-style: lower-roman; }
        .chapter-body ol[type="I"] { list-style: upper-roman; }
        .chapter-body li { margin: 0.25em 0; }
        .chapter-body li > p { margin: 0.2em 0; }
        .chapter-body ul ul, .chapter-body ol ol, .chapter-body ul ol, .chapter-body ol ul { margin: 0.2em 0; }
        .chapter-body li::marker { color: #3e61e2; }
        /* Tableaux : défilement horizontal DANS leur cadre sur petit écran ; la page ne déborde jamais. */
        .chapter-body .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 1em 0; border-radius: .5rem;
            background: linear-gradient(to right, #fff 30%, rgba(255,255,255,0)), linear-gradient(to left, #fff 30%, rgba(255,255,255,0)) 100% 0,
                        radial-gradient(farthest-side at 0 50%, rgba(18,26,63,.18), transparent), radial-gradient(farthest-side at 100% 50%, rgba(18,26,63,.18), transparent) 100% 0;
            background-repeat: no-repeat; background-size: 2rem 100%, 2rem 100%, .75rem 100%, .75rem 100%; background-attachment: local, local, scroll, scroll; }
        /* Tableau plus large que l'écran : indication de défilement et première colonne fixe (libellés des lignes). */
        .chapter-body .table-scroll.overflows::before { content: "↔ Faites glisser pour voir tout le tableau"; display: block; position: sticky; left: 0;
            font-size: .78rem; color: #64748b; padding: 0 0 .35rem; }
        /* Bordures séparées (aspect identique) : avec des bordures fusionnées, le texte qui glisse sous la colonne fixe transparaît. */
        .chapter-body .table-scroll.overflows table { border-collapse: separate; border-spacing: 0; border-top: 1px solid #cbd5e1; border-left: 1px solid #cbd5e1; }
        .chapter-body .table-scroll.overflows th, .chapter-body .table-scroll.overflows td { border-width: 0 1px 1px 0; }
        .chapter-body .table-scroll.overflows .sticky-col { position: sticky; left: 0; z-index: 1; background-color: #fff; box-shadow: 1px 0 0 #cbd5e1; }
        .chapter-body .table-scroll.overflows th.sticky-col { background-color: #eef3ff; }
        /* Grand écran : un tableau plus large que la colonne de texte en sort, centré (jusqu'à ≈ 1150 px),
           au lieu d'être coupé alors que la place existe de part et d'autre. */
        @media (min-width: 1024px) {
            .chapter-body .table-scroll.is-wide { width: min(calc(100vw - 10rem), 66rem); position: relative; left: 50%; transform: translateX(-50%);
                background: #fff; box-shadow: 0 1px 2px rgba(16, 24, 64, .04), 0 6px 18px -8px rgba(16, 24, 64, .12); }
            /* Cellules opaques : le cadre de la colonne de lecture ne transparaît pas à travers le tableau élargi. */
            .chapter-body .table-scroll.is-wide td { background-color: #fff; }
            .chapter-body .table-scroll.is-wide tr:nth-child(even) td { background-color: #fafbfe; }
        }
        .chapter-body table { border-collapse: collapse; font-size: 0.93rem; line-height: 1.5; min-width: 100%; }
        .chapter-body th, .chapter-body td { border: 1px solid #cbd5e1; padding: 0.5rem 0.65rem; vertical-align: top; text-align: start; min-width: 7rem; }
        .chapter-body td p, .chapter-body th p { margin: 0.2em 0; }
        .chapter-body th { background: #eef3ff; color: #1f3083; font-weight: 700; }
        .chapter-body img { display: block; max-width: 100%; height: auto; margin: 1em auto; border-radius: 0.4rem; }
        .chapter-body a { color: #2338a0; text-decoration: underline; text-underline-offset: 2px; overflow-wrap: anywhere; }
        .chapter-body strong, .chapter-body b { font-weight: 700; }
        .chapter-body em, .chapter-body i { font-style: italic; }
        .chapter-body u { text-decoration: underline; }
        .chapter-body s, .chapter-body strike { text-decoration: line-through; }
        .chapter-body sup, .chapter-body sub { font-size: 0.75em; line-height: 0; }
        .chapter-body blockquote { border-left: 4px solid #f8b821; background: #fffaeb; border-radius: 0 .75rem .75rem 0; padding: .85rem 1.1rem; color: #3b2f12; margin: 1.2em 0; }
        .chapter-body pre, .chapter-body code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9em; text-align: left !important; }
        .chapter-body pre { background: #121a3f; color: #e8edff; padding: 0.9rem 1rem; border-radius: 0.75rem; overflow: auto; }
        .chapter-body :not(pre) > code { background: #eef3ff; color: #1f3083; padding: .1em .35em; border-radius: .3rem; }
        .chapter-body hr { border: 0; border-top: 1px solid #e2e8f0; margin: 1.5em 0; }
    </style>
@endonce

@once
    <script>
        // Marque les tableaux plus larges que leur cadre (téléphone) : indication « Faites glisser » + colonne fixe.
        (() => {
            const width = (tr) => [...tr.cells].reduce((n, cell) => n + (cell.colSpan || 1), 0);
            const mark = () => document.querySelectorAll('.chapter-body .table-scroll').forEach((box) => {
                const table = box.querySelector('table');
                if (!table) return;
                // Plus large que la COLONNE de texte (mesure stable, indépendante de l'élargissement) : peut en sortir.
                const column = box.parentElement.clientWidth - parseFloat(getComputedStyle(box.parentElement).paddingLeft) - parseFloat(getComputedStyle(box.parentElement).paddingRight);
                box.classList.toggle('is-wide', table.scrollWidth > column + 4);
                // Défile encore malgré tout (téléphone, très grand tableau) : indication + colonne fixe.
                const overflows = table.scrollWidth > box.clientWidth + 4;
                box.classList.toggle('overflows', overflows);
                if (!overflows || box.dataset.stickyReady) return;
                // Colonne fixe : seulement sur les lignes complètes. Sous une cellule qui s'étend sur
                // plusieurs lignes (rowspan), la première cellule d'une ligne n'est pas en colonne 1.
                const columns = Math.max(...[...table.rows].map(width));
                [...table.rows].forEach((tr) => {
                    if (tr.cells.length && width(tr) === columns && (tr.cells[0].colSpan || 1) === 1) tr.cells[0].classList.add('sticky-col');
                });
                box.dataset.stickyReady = '1';
            });
            document.addEventListener('DOMContentLoaded', mark);
            window.addEventListener('resize', mark);
            document.addEventListener('toggle', mark, true); // sommaire / blocs repliables
        })();
    </script>
@endonce

<article {{ $attributes->merge(['class' => 'chapter-body sm:rounded-2xl sm:border sm:bg-white sm:p-8 lg:px-12', 'lang' => 'fr']) }}>
    {!! $html !!}
</article>
