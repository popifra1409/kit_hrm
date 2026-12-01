<?php

namespace App\Support;

/**
 * Les tailles que la machine accepte réellement de lire : le `php.ini` qui sert l'API, borné par
 * ce que l'exploitant garantit sur le serveur web. Le validateur Laravel prend la plus sévère des
 * deux — une règle `max:` plus haute serait une promesse, et une plus basse refuserait une pièce
 * que l'écran annonce bonne.
 *
 * La nuance coûte cher à l'employé. Un corps au-delà de `post_max_size` n'atteint jamais
 * Laravel : `$_POST` et `$_FILES` arrivent vides, le validateur réclame alors « tous les
 * champs », et l'écran affiche une erreur de saisie pour un problème de poids. Une pièce
 * au-delà d'`upload_max_filesize` est plus vicieuse encore : le formulaire passe, la pièce
 * disparaît, et le serveur répond qu'elle n'a pas été jointe. Dans les deux cas le navigateur
 * ne peut pas deviner les chiffres — il faut les lui publier.
 *
 * Le serveur web (nginx `client_max_body_size`, `LimitRequestBody` d'Apache) peut borner plus
 * bas que PHP sans que PHP le sache : ce plafond-là ne se lit nulle part depuis le code. C'est
 * `config/census.php` qui le consigne, à la main, pour le serveur qui sert réellement l'API.
 * `payload()` publie le plus sévère des deux chiffres — jamais l'un sans l'autre.
 */
class UploadCeiling
{
    /**
     * Marge laissée à l'enveloppe multipart — noms de champs, en-têtes de parties, et tout le
     * texte déjà saisi — puisque `post_max_size` comme `client_max_body_size` comptent le corps
     * entier, pièces et formulaire.
     */
    private const ENVELOPE_BYTES = 1_048_576;

    /** Valeurs d'un `php.ini` standard ; servent de repli quand la directive est muette. */
    private const FALLBACK_PER_FILE_BYTES = 2_097_152;

    private const FALLBACK_MAX_FILES = 20;

    /** Pas de réglage de l'exploitant ? le vhost documenté dans DEPLOYMENT.md : nginx 20M. */
    private const FALLBACK_BODY_BYTES = 20_971_520;

    /**
     * Ce que `/app-info` publie pour que l'écran borne ses promesses sur le serveur.
     *
     * `guaranteed` est la signature : elle dit à l'écran que les trois chiffres sont déjà le
     * plus sévère du `php.ini` et du plafond d'exploitation, donc qu'il peut les promettre tels
     * quels. Un serveur plus ancien ne publie que son `php.ini` — parfois 2 Go là où nginx coupe
     * à 1 Mo — et n'a pas vocation à relever les promesses d'un écran.
     *
     * @return array{per_file_bytes: int, total_bytes: int|null, max_files: int, guaranteed: bool}
     */
    public static function payload(): array
    {
        // file_uploads = Off : aucune pièce n'arrivera jamais, quoi qu'annonce upload_max_filesize.
        // Le dire vaut mieux qu'un champ qui promet 2 Mio pour rien.
        if (!filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            return ['per_file_bytes' => 0, 'total_bytes' => 0, 'max_files' => 0, 'guaranteed' => true];
        }

        return [
            'per_file_bytes' => self::perFileBytes(),
            'total_bytes' => self::totalBytes(),
            'max_files' => self::maxFiles(),
            'guaranteed' => true,
        ];
    }

    /**
     * Le corps qu'un envoi peut faire, enveloppe déduite — ce que `post_max_size` comme
     * `client_max_body_size` regardent. `null` seulement si aucune des deux sources ne borne :
     * l'écran garde alors sa propre marge plutôt qu'une promesse inventée.
     */
    public static function totalBytes(): ?int
    {
        $post = self::bytes((string) ini_get('post_max_size'), 0);
        $guaranteed = self::guaranteed('max_body_bytes', self::FALLBACK_BODY_BYTES);
        $total = $post > 0
            ? min(self::room($post), self::room($guaranteed))
            : self::room($guaranteed);

        return $total > 0 ? $total : null;
    }

    /**
     * La taille d'une pièce que le serveur accepte de lire : ce que dit le `php.ini`, jamais plus
     * que la règle que le validateur applique. C'est le chiffre que la règle `max:` doit porter.
     */
    public static function perFileBytes(): int
    {
        return max(0, min(
            self::bytes(ini_get('upload_max_filesize'), self::FALLBACK_PER_FILE_BYTES),
            self::guaranteed('per_file_bytes', self::FALLBACK_PER_FILE_BYTES),
        ));
    }

    /** Le nombre de pièces qu'un même envoi transporte, tel que PHP les lit. */
    public static function maxFiles(): int
    {
        return max(1, min(
            self::bytes(ini_get('max_file_uploads'), self::FALLBACK_MAX_FILES),
            self::guaranteed('max_files', self::FALLBACK_MAX_FILES),
        ));
    }

    /**
     * La garantie de l'exploitant (`config/census.php`). Une valeur absente, négative ou à zéro —
     * un `env` vidé par erreur — tombe sur le plafond standard plutôt que de publier « 0 octet »
     * et de faire croire à un serveur sourd aux pièces jointes.
     */
    private static function guaranteed(string $key, int $fallback): int
    {
        $value = (int) config("census.uploads.$key");

        return $value > 0 ? $value : $fallback;
    }

    /** Ce qui reste pour les pièces une fois l'enveloppe multipart déduite. */
    private static function room(int $body): int
    {
        return max(0, $body - self::ENVELOPE_BYTES);
    }

    /**
     * « 2M », « 8M », « 8192 », « 1G » → octets. La notation abrégée de PHP ne retient que la
     * partie entière du nombre, et une valeur vide ou illisible tombe sur le repli.
     */
    public static function toBytes(string|false|null $value, int $fallback): int
    {
        $value = trim((string) $value);

        if ($value === '' || !preg_match('/^(\d+)\s*([kmg]?)$/i', $value, $m)) {
            return $fallback;
        }

        return (int) $m[1] * ['' => 1, 'k' => 1_024, 'm' => 1_048_576, 'g' => 1_073_741_824][strtolower($m[2])];
    }

    private static function bytes(string|false|null $value, int $fallback): int
    {
        return self::toBytes($value, $fallback);
    }
}
