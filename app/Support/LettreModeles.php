<?php

namespace App\Support;

use App\Models\Ligue;

/**
 * Modèles de lettres de la ligue : destinataire, objet et texte proposés, que la ligue corrige
 * avant d'imprimer. Le texte reste un brouillon : les passages entre crochets [ … ] sont à
 * compléter.
 */
class LettreModeles
{
    /** @return array<string, array{label: string, icon: string, destinataire: string, objet: string, corps: string, ampliations: string}> */
    public static function all(Ligue $ligue): array
    {
        $nomLigue = self::title($ligue->nom);
        $region = self::title($ligue->region ?: '[région]');

        return [
            'audience_gouverneur' => [
                'label' => 'Demande d\'audience au Gouverneur',
                'icon' => 'fa-landmark',
                'destinataire' => "Monsieur le Gouverneur de la Région de {$region}",
                'objet' => 'Demande d\'audience',
                'corps' => "Monsieur le Gouverneur,\n\n"
                    . "J'ai l'honneur de venir très respectueusement solliciter auprès de votre haute bienveillance une audience au profit d'une délégation du bureau de la {$nomLigue}.\n\n"
                    . "Cette audience nous permettra de vous présenter la Ligue, ses activités et ses projets pour le développement du taekwondo dans la région, ainsi que la délégation qui représentera la région au [nom de la compétition, dates et lieu], et de solliciter votre soutien et vos conseils.\n\n"
                    . "Nous nous tenons à votre disposition pour la date et l'heure qui vous conviendront.\n\n"
                    . "Dans l'attente d'une suite favorable, je vous prie d'agréer, Monsieur le Gouverneur, l'expression de ma très haute considération.",
                'ampliations' => "Direction Régionale de la Jeunesse et des Sports de {$region}\nFédération Malienne de Taekwondo\nArchives",
            ],
            'soutien' => [
                'label' => 'Demande de soutien',
                'icon' => 'fa-hand-holding-heart',
                'destinataire' => "Monsieur le Maire de la Commune Urbaine de {$region}",
                'objet' => 'Demande de soutien',
                'corps' => "Monsieur le Maire,\n\n"
                    . "J'ai l'honneur de solliciter votre soutien en faveur de la {$nomLigue}, qui encadre les pratiquants de taekwondo de la région.\n\n"
                    . "Ce soutien nous permettrait de [préciser : participation au championnat national, organisation d'une compétition, équipement des salles…]. Le besoin est estimé à [montant] FCFA.\n\n"
                    . "Nous restons à votre disposition pour tout renseignement complémentaire.\n\n"
                    . "Dans l'attente d'une suite favorable, je vous prie d'agréer, Monsieur le Maire, l'expression de ma haute considération.",
                'ampliations' => "Direction Régionale de la Jeunesse et des Sports de {$region}\nArchives",
            ],
            'invitation' => [
                'label' => 'Invitation',
                'icon' => 'fa-envelope-open-text',
                'destinataire' => 'Monsieur [titre et fonction du destinataire]',
                'objet' => 'Invitation',
                'corps' => "Monsieur,\n\n"
                    . "J'ai l'honneur de vous inviter à [nom de l'événement], organisé par la {$nomLigue} le [date] à partir de [heure], à [lieu].\n\n"
                    . "Votre présence honorera les pratiquants et l'ensemble de la famille du taekwondo de la région.\n\n"
                    . "Je vous prie d'agréer, Monsieur, l'expression de ma haute considération.",
                'ampliations' => 'Archives',
            ],
            'remerciement' => [
                'label' => 'Lettre de remerciement',
                'icon' => 'fa-heart',
                'destinataire' => 'Monsieur [titre et fonction du destinataire]',
                'objet' => 'Remerciements',
                'corps' => "Monsieur,\n\n"
                    . "Au nom de la {$nomLigue} et de l'ensemble de ses pratiquants, j'ai l'honneur de vous adresser nos sincères remerciements pour [préciser : votre soutien, votre présence, votre accueil…].\n\n"
                    . "Votre geste contribue au développement du taekwondo dans la région.\n\n"
                    . "Je vous prie d'agréer, Monsieur, l'expression de ma profonde gratitude et de ma haute considération.",
                'ampliations' => 'Archives',
            ],
            'libre' => [
                'label' => 'Lettre libre',
                'icon' => 'fa-file-lines',
                'destinataire' => '',
                'objet' => '',
                'corps' => "Monsieur,\n\n\n\nJe vous prie d'agréer, Monsieur, l'expression de ma haute considération.",
                'ampliations' => 'Archives',
            ],
        ];
    }

    /** Expéditeur proposé : « Le Président de la Ligue Régionale de Taekwondo de Ségou ». */
    public static function expediteur(Ligue $ligue): string
    {
        return 'Le Président de la ' . self::title($ligue->nom);
    }

    /** « LIGUE REGIONALE DE TAEKWONDO DE SEGOU » → « Ligue Régionale de Taekwondo de Ségou ». */
    public static function title(?string $text): string
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim((string) $text)), -1, PREG_SPLIT_NO_EMPTY);
        $accents = ['regionale' => 'régionale', 'segou' => 'ségou', 'federation' => 'fédération', 'malienne' => 'malienne'];
        $small = ['de', 'du', 'des', 'la', 'le', 'les', 'et', "d'", "l'"];

        return collect($words)->map(function ($w, $i) use ($accents, $small) {
            $w = $accents[$w] ?? $w;

            return $i > 0 && in_array($w, $small, true) ? $w : mb_convert_case(mb_substr($w, 0, 1), MB_CASE_UPPER) . mb_substr($w, 1);
        })->implode(' ');
    }
}
