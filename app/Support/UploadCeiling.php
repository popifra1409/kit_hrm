<?php

namespace App\Support;

/**
 * Les tailles que la machine accepte réellement de lire, calculées depuis le `php.ini` qui
 * sert l'API — et non depuis la règle écrite dans le validateur Laravel.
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
 * pourquoi l'écran ne promette jamais plus que les valeurs qu'il connaît déjà, même si ce
 * payload en annonce de plus larges.
 */
class UploadCeiling
{
    /**
     * Marge laissée à l'enveloppe multipart — noms de champs, en-têtes de parties, et tout le
     * texte déjà saisi — puisque `post_max_size` compte le corps entier, pièces et formulaire.
     */
    private const ENVELOPE_BYTES = 1_048_576;

    /** Valeurs d'un `php.ini` standard ; servent de repli quand la directive est muette. */
    private const FALLBACK_PER_FILE_BYTES = 2_097_152;

    private const FALLBACK_MAX_FILES = 20;

    /**
     * Ce que `/app-info` publie pour que l'écran borne ses promesses sur le serveur.
     *
     * @return array{per_file_bytes: int, total_bytes: int|null, max_files: int}
     */
    public static function payload(): array
    {
        // file_uploads = Off : aucune pièce n'arrivera jamais, quoi qu'annonce upload_max_filesize.
        // Le dire vaut mieux qu'un champ qui promet 2 Mio pour rien.
        if (!filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            return ['per_file_bytes' => 0, 'total_bytes' => 0, 'max_files' => 0];
        }

        $perFile = self::bytes(ini_get('upload_max_filesize'), self::FALLBACK_PER_FILE_BYTES);

        // post_max_size = 0 : illimité côté PHP, donc seul le serveur web borne. On ne l'invente
        // pas — null laisse à l'écran sa propre marge, plus sévère que l'inconnu.
        $post = self::bytes((string) ini_get('post_max_size'), 0);

        return [
            'per_file_bytes' => $perFile,
            'total_bytes' => $post > 0 ? max($perFile, $post - self::ENVELOPE_BYTES) : null,
            'max_files' => max(1, self::bytes(ini_get('max_file_uploads'), self::FALLBACK_MAX_FILES)),
        ];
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
