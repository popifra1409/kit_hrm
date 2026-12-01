<?php

/**
 * Les tailles que le portail promet pour les pièces du recensement.
 *
 * Le `php.ini` ne suffit pas à dire ce qu'un envoi peut peser : nginx (`client_max_body_size`),
 * `LimitRequestBody` d'Apache ou le plafond de Cloudflare coupent la requête *avant* PHP, qui
 * n'en sait rien et annonce donc un chiffre plus large que ce que la machine lit vraiment. Un
 * écran qui suivrait le seul `php.ini` promettrait 2 Go là où le corps meurt à 20 Mo — sans
 * aucune réponse reconnaissable, le symptôme même que ces valeurs veulent éviter.
 *
 * Ces réglages sont la garantie posée par l'exploitant sur le serveur qui sert l'API.
 * `UploadCeiling` n'en publie jamais de plus large que ce que le `php.ini` supporte, ni de plus
 * large que ce que l'exploitant garantit : le plus sévère des deux devient la promesse.
 */
return [
    'uploads' => [
        /**
         * Corps complet d'une requête : les pièces, l'enveloppe multipart et tout le texte déjà
         * saisi. 20 Mo, c'est le `client_max_body_size` du vhost documenté dans DEPLOYMENT.md.
         */
        'max_body_bytes' => (int) env('CENSUS_MAX_BODY_BYTES', 20 * 1024 * 1024),

        /**
         * Une seule pièce. Ce chiffre est aussi la règle que le serveur applique (`max:2048`),
         * il n'existe pas deux endroits où le changer.
         */
        'per_file_bytes' => (int) env('CENSUS_PER_FILE_BYTES', 2 * 1024 * 1024),

        /** `max_file_uploads` : au-delà, PHP ne dit rien, il ne reçoit pas la pièce de trop. */
        'max_files' => (int) env('CENSUS_MAX_FILES', 20),
    ],
];
