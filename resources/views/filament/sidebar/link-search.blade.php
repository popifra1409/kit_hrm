@php
    /** @var list<array{label: string, group: string, url: string}> $links */
    $count = count($links);
@endphp

<div class="fi-sidebar-link-search">
    <label for="sidebar-link-search" class="sr-only">Chercher un lien du menu</label>

    <input
        id="sidebar-link-search"
        type="search"
        autocomplete="off"
        placeholder="Chercher un lien ({{ $count }})"
        class="w-full rounded-lg bg-gray-400/20 py-2 ps-3 pe-3 text-sm text-gray-700 shadow-sm outline-none transition duration-75 placeholder:text-gray-500 focus:bg-white focus:text-gray-900 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:placeholder:text-gray-400"
    >

    <ul id="sidebar-link-search-results" class="mt-2 flex flex-col gap-y-1"></ul>

    <p id="sidebar-link-search-none" class="mt-2 text-xs text-gray-500 dark:text-gray-400"></p>
</div>

<script type="application/json" id="sidebar-links">{!! json_encode($links, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

<script>
(function () {
    // Les éléments du menu sont rendus *après* ce bloc par Filament : l'initialisation attend
    // donc la fin du balisage, sinon le conteneur du menu n'existe pas encore.
    function init() {
        var input = document.getElementById('sidebar-link-search');
        var list = document.getElementById('sidebar-link-search-results');
        var none = document.getElementById('sidebar-link-search-none');
        var groups = document.querySelector('.fi-sidebar-nav-groups');
        var source = document.getElementById('sidebar-links');

        if (! input || ! list || ! none || ! groups || ! source) {
            return;
        }

        var links = [];

        try {
            links = JSON.parse(source.textContent) || [];
        } catch (error) {
            links = [];
        }

        var LIMIT = 12;

        // « Paie » se trouve aussi écrit « paie », « sœur » aussi « soeur », « D.I.P.E. » aussi
        // « dipe ». C'est ici que le texte se plie — pas côté serveur : c'est ici que la frappe
        // arrive, et une règle écrite deux fois finit par diverger.
        //
        // Les deux lignes d'accents sont solidaires et mesurées : `[^a-z0-9]` est ASCII, donc sans
        // la décomposition NFD « Génération » se plierait « g n ration » et ne se retrouverait plus.
        // La coupe des diacritiques seuls ne change rien en apparence (la forme collée recolle),
        // mais elle garde les mots entiers dans la partie espacée du texte cherché — donc le
        // classement par préfixe.
        function fold(text) {
            return String(text)
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/œ/g, 'oe')
                .replace(/[^a-z0-9]+/g, ' ')
                .trim();
        }

        // Le menu n'affiche que des adresses de l'application. Un texte d'étiquette ne devient
        // jamais une instruction exécutée au clic — et une ligne sans adresse exploitable n'est
        // pas un résultat, sinon l'écran annoncerait dix correspondances pour n'en montrer aucune.
        function usable(url) {
            return /^(?:\/\S*|https?:\/\/\S+)$/.test(String(url));
        }

        function rank(link, tokens) {
            if (! usable(link.url)) {
                return -1;
            }

            var label = fold(link.label);
            var group = fold(link.group);
            // La forme collée (« generationdipe ») est ce qui fait trouver un sigle tapé sans
            // espaces ni points, alors que l'écran l'écrit « Génération D.I.P.E. ».
            var needle = label + ' ' + group + ' ' + label.replace(/ /g, '') + ' ' + group.replace(/ /g, '');
            var i;

            for (i = 0; i < tokens.length; i++) {
                if (needle.indexOf(tokens[i]) === -1) {
                    return -1;
                }
            }

            if (label.indexOf(tokens[0]) === 0) {
                return 0;
            }

            return label.indexOf(tokens[0]) === -1 ? 2 : 1;
        }

        function row(link) {
            var li = document.createElement('li');
            var a = document.createElement('a');

            a.href = String(link.url);
            a.className = 'flex items-baseline gap-x-2 rounded-lg px-2 py-1.5 text-sm font-medium text-gray-700 outline-none transition duration-75 hover:bg-gray-100 focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-white/5';
            a.textContent = String(link.label);

            if (link.group) {
                var caption = document.createElement('span');

                caption.className = 'truncate text-xs font-normal text-gray-400 dark:text-gray-500';
                caption.textContent = String(link.group);
                a.appendChild(caption);
            }

            li.appendChild(a);

            return li;
        }

        function clear(container) {
            while (container.firstChild) {
                container.removeChild(container.firstChild);
            }
        }

        function update() {
            var tokens = fold(input.value).split(' ');
            var kept = [];
            var i;

            for (i = 0; i < tokens.length; i++) {
                if (! tokens[i]) {
                    continue;
                }

                // Le pluriel se lit sans son « s » : celui qui tape « conges » cherche bien
                // « Congé annuel ». La coupe s'arrête aux mots assez longs pour qu'un « pas »
                // ne devienne pas « pa » — et aille proposer la paie.
                kept.push(tokens[i].length >= 5 && tokens[i].slice(-1) === 's' ? tokens[i].slice(0, -1) : tokens[i]);
            }

            clear(list);
            none.textContent = '';

            if (kept.length === 0) {
                // Rien de cherché : le menu reprend sa place. Le style en ligne l'emporte sur la
                // classe `flex`, que l'attribut `hidden` ne saurait annuler.
                list.style.display = 'none';
                none.style.display = 'none';
                groups.style.display = '';

                return;
            }

            groups.style.display = 'none';
            list.style.display = '';

            var matches = [];

            links.forEach(function (link) {
                var score = rank(link, kept);

                if (score >= 0) {
                    matches.push({ link: link, score: score });
                }
            });

            matches.sort(function (a, b) {
                return a.score - b.score;
            });

            if (matches.length === 0) {
                none.style.display = '';
                none.textContent = 'Aucun lien ne correspond à « ' + input.value + ' ».';

                return;
            }

            none.style.display = 'none';

            matches.slice(0, LIMIT).forEach(function (match) {
                list.appendChild(row(match.link));
            });

            if (matches.length > LIMIT) {
                none.style.display = '';
                none.textContent = '… et ' + (matches.length - LIMIT) + ' autre(s) — précise ta recherche.';
            }
        }

        list.style.display = 'none';
        none.style.display = 'none';

        input.addEventListener('input', update);
        input.addEventListener('search', update);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                input.value = '';
                update();
                input.blur();

                return;
            }

            if (event.key !== 'Enter') {
                return;
            }

            var first = list.querySelector('a');

            if (first) {
                event.preventDefault();
                window.location.assign(first.href);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
