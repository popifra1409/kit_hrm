<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Ce qui s'appuie encore sur une ligne avant qu'on la supprime définitivement.
 *
 * La source est le schéma lui-même, pas une liste tenue à la main : les 134 clés étrangères du
 * projet évoluent avec chaque migration, et une corbeille qui oublierait une table promettrait une
 * suppression définitive « sans risque » qui casserait des lignes.
 *
 * Trois sorts différents, selon la règle de la clé :
 *  - CASCADE : l'enfant part avec la fiche, sans retour ;
 *  - SET NULL : l'enfant reste mais perd le lien — un employé sans département après une
 *    restauration n'est pas un employé « comme avant » ;
 *  - RESTRICT / NO ACTION : la base refuse la suppression, et renverrait une erreur SQL nue.
 *
 * Les trois bloquent. Le message, lui, doit dire lequel.
 */
class DeletionReferences
{
    /**
     * Libellés français, au pluriel, de chaque table qui peut servir d'enfant. La sonde échoue si un
     * nom de table traverse le message : mieux vaut un libellé manquant, visible, qu'un snake_case
     * livré à l'agent.
     */
    private const LIBELLES = [
        'absences' => 'absences',
        'account_activation_requests' => 'demandes d’activation de compte',
        'account_deletions' => 'demandes de suppression de compte',
        'advancements' => 'avancements',
        'attendances' => 'pointages',
        'census_submissions' => 'recensements',
        'cnps_pre_registrations' => 'pré-immatriculations CNPS',
        'contracts' => 'contrats',
        'conversation_participants' => 'participants de conversation',
        'conversations' => 'conversations',
        'departments' => 'départements',
        'dependents' => 'ayants droit',
        'directions' => 'directions',
        'document_acknowledgments' => 'accusés de réception de document',
        'documents' => 'documents',
        'employee_advancement_history' => 'historiques d’avancement',
        'employee_affectations' => 'affectations',
        'employee_assignment_history' => 'changements d’affectation',
        'employee_cards' => 'cartes professionnelles',
        'employee_diplomas' => 'diplômes',
        'employee_evaluations' => 'évaluations',
        'employees' => 'employés',
        'leave_balances' => 'soldes de congés',
        'leave_decisions' => 'décisions de congé',
        'leaves' => 'congés',
        'medical_activities' => 'activités médicales',
        'medical_departments' => 'départements médicaux',
        'messages' => 'messages',
        'payrolls' => 'bulletins de paie',
        'performance_evaluations' => 'évaluations de performance',
        'qualifications' => 'qualifications',
        'quotpart_distributions' => 'distributions de quote-part',
        'replacements' => 'remplacements',
        'sectors' => 'secteurs',
        'services' => 'services',
        'sub_directions' => 'sous-directions',
        'trade_bodies' => 'corps de métier',
        'training_participants' => 'participants aux formations',
        'trainings' => 'formations',
        'users' => 'comptes utilisateurs',
    ];

    /** @var array<string, list<array{table: string, column: string, cle: string, regle: string}>>|null */
    private static ?array $graphe = null;

    /**
     * Les enfants réellement présents sous cette ligne, table par table.
     *
     * @return list<array{table: string, label: string, nombre: int, regle: string}>
     */
    public static function of(Model $ligne): array
    {
        $cle = $ligne->getKey();

        if ($cle === null) {
            return [];
        }

        $enfants = [];

        foreach (self::graphe()[$ligne->getTable()] ?? [] as $reference) {
            // La clé étrangère peut porter sur une autre colonne que l'identifiant : on compare à la
            // colonne visée par la contrainte, pas à `id` par hypothèse.
            if ($reference['cle'] !== $ligne->getKeyName()) {
                continue;
            }

            $nombre = DB::table($reference['table'])->where($reference['column'], $cle)->count();

            if ($nombre > 0) {
                $enfants[] = [
                    'table' => $reference['table'],
                    'label' => self::LIBELLES[$reference['table']] ?? $reference['table'],
                    'nombre' => $nombre,
                    'regle' => $reference['regle'],
                ];
            }
        }

        return $enfants;
    }

    public static function bloque(Model $ligne): bool
    {
        return self::of($ligne) !== [];
    }

    /**
     * La phrase que l'agent lit avant de cliquer. Nulle quand rien ne s'appuie sur la ligne.
     */
    public static function message(Model $ligne): ?string
    {
        $enfants = self::of($ligne);

        if ($enfants === []) {
            return null;
        }

        $detruits = [];
        $detaches = [];
        $refuses = [];

        foreach ($enfants as $enfant) {
            $brique = $enfant['nombre'].' '.self::quantifie($enfant['label'], $enfant['nombre']);

            match ($enfant['regle']) {
                'CASCADE' => $detruits[] = $brique,
                'SET NULL' => $detaches[] = $brique,
                default => $refuses[] = $brique,
            };
        }

        $sorts = [];

        if ($detruits) {
            // Un verbe plutôt qu'un participe : « 1 qualification supprimé » trahirait le genre du
            // libellé, et le dictionnaire ne le porte pas. « part » est déjà la forme singulière.
            $sorts[] = implode(', ', $detruits).' part'.self::accord($detruits, 'ent', '').' avec elle';
        }

        if ($detaches) {
            $sorts[] = implode(', ', $detaches).' perdr'.self::accord($detaches, 'ont', 'a').' ce rattachement';
        }

        if ($refuses) {
            $sorts[] = 'la base refusera la suppression à cause de '.implode(', ', $refuses);
        }

        return 'Cette fiche n’est pas seule : '.implode(' ; ', $sorts).'. Restaure-la, ou vide d’abord ce qui s’appuie sur elle.';
    }

    /**
     * Le graphe des clés entrantes, une lecture de schéma par requête de page.
     *
     * @return array<string, list<array{table: string, column: string, cle: string, regle: string}>>
     */
    private static function graphe(): array
    {
        if (self::$graphe !== null) {
            return self::$graphe;
        }

        $lignes = DB::select("
            select tc.table_name as source, kcu.column_name as colonne,
                   ccu.table_name as cible, ccu.column_name as cle_visee, rc.delete_rule as regle
            from information_schema.table_constraints tc
            join information_schema.referential_constraints rc on rc.constraint_name = tc.constraint_name
            join information_schema.key_column_usage kcu on kcu.constraint_name = tc.constraint_name
            join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name
            where tc.constraint_type = 'FOREIGN KEY'
        ");

        $graphe = [];

        foreach ($lignes as $ligne) {
            $graphe[$ligne->cible][] = [
                'table' => $ligne->source,
                'column' => $ligne->colonne,
                'cle' => $ligne->cle_visee,
                'regle' => $ligne->regle,
            ];
        }

        return self::$graphe = $graphe;
    }

    /**
     * « 1 bulletin » ne s'écrit pas « 1 bulletins ». La table est au pluriel dans le dictionnaire,
     * on ne rend que le premier mot au singulier — les composés (« demandes d'activation ») gardent
     * leur second terme tel quel, c'est le premier qui porte le nombre.
     */
    private static function quantifie(string $libelle, int $nombre): string
    {
        if ($nombre > 1) {
            return $libelle;
        }

        $mots = explode(' ', $libelle);
        $premier = $mots[0];

        // Les pluriels en -x deviennent -e (employés → employé), ceux en -s/-eu perdent leur marque.
        $singulier = match (true) {
            str_ends_with($premier, 'aux') => substr($premier, 0, -3).'al',
            str_ends_with($premier, 's') => substr($premier, 0, -1),
            default => $premier,
        };

        $mots[0] = $singulier;

        return implode(' ', $mots);
    }

    /**
     * Une seule terminaison pour tous les groupes de même sorts : les groupes sont énoncés au pluriel
     * (« 56 employés, 4 services »), le verbe s'accorde donc au pluriel, sauf si un seul élément de
     * un porte le groupe (« 1 bulletin »).
     */
    private static function accord(array $groupe, string $pluriel, string $singulier): string
    {
        return count($groupe) === 1 && str_starts_with($groupe[0], '1 ') ? $singulier : $pluriel;
    }
}
