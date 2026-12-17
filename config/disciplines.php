<?php

/*
 * Profils des disciplines d'arts martiaux. Une fédération choisit sa discipline ; ses
 * compétitions et cartes en prennent le vocabulaire :
 *  - corners     : les deux coins d'un combat (1 = en haut du tableau, 2 = en bas)
 *  - color_grade : nom des grades de couleur (code interne KEUP dans la table grades)
 *  - presets     : catégories de poids proposées (groupe => âges + limites par sexe,
 *                  null = catégorie « + » sans limite). Vide : catégories à créer à la main.
 *  - bronze      : règle par défaut, modifiable par compétition (deux | match)
 *  - tolerance_g : tolérance de pesée par défaut en grammes, modifiable par compétition :
 *                  un athlète reste dans une catégorie jusqu'à « limite + tolérance »
 *  - chrono      : durées par défaut du chrono d'arbitrage (secondes) : manche, repos, nombre
 *                  de manches ; modifiables sur la page du chrono
 *  - rounds_to_win : combat en manches, nombre de manches à gagner (taekwondo : 2, donc
 *                  3 manches au plus) ; le score chiffré compte alors les manches gagnées
 *  - forms       : épreuve technique des compétitions (poomsae, kata) : nom et catégories
 *                  d'âge, en individuel et en paire / équipe (absent : « Formes », âges libres)
 *  - decisions   : modes de victoire (points, pénalités, arrêt, abandon, forfait,
 *                  disqualification) ; à défaut, les intitulés génériques de Discipline
 *
 * Les limites de poids reprennent les règlements internationaux connus : elles restent
 * modifiables dans chaque compétition et sont à vérifier avec la fédération nationale.
 */
return [
    'taekwondo' => [
        'label' => 'Taekwondo',
        'corners' => [
            1 => ['name' => 'Bleu (Chung)', 'short' => 'Bleu', 'color' => '#1d4ed8'],
            2 => ['name' => 'Rouge (Hong)', 'short' => 'Rouge', 'color' => '#b91c1c'],
        ],
        'color_grade' => 'Keup',
        'bronze' => 'deux',
        'tolerance_g' => 500, // règle des compétitions de taekwondo : limite + 500 g
        'rounds_to_win' => 2, // chaque manche a un vainqueur ; le premier à 2 manches gagne
        'score_example' => '2-1',
        'chrono' => ['round' => 120, 'rest' => 60, 'rounds' => 3], // 3 manches de 2 min, 1 min de repos
        // Décisions d'une manche (World Taekwondo) ; « points » = au score de la manche.
        'round_decisions' => [
            'points' => ['label' => 'Aux points (PTF)', 'short' => ''],
            'ecart' => ['label' => 'Écart de points (PTG)', 'short' => 'PTG'],
            'point_or' => ['label' => 'Point en or (GDP)', 'short' => 'GDP'],
            'superiorite' => ['label' => 'Supériorité (SUP)', 'short' => 'SUP'],
            'penalites' => ['label' => 'Gam-jeom (PUN)', 'short' => 'PUN'],
        ],
        // Décisions officielles (World Taekwondo) ; « points » = victoire aux manches.
        'decisions' => [
            'points' => ['label' => 'Aux points (manches)', 'short' => ''],
            'penalites' => ['label' => 'Gam-jeom (trop de fautes)', 'short' => 'PUN'],
            'arret' => ['label' => 'Arrêt de l\'arbitre (RSC)', 'short' => 'RSC'],
            'abandon' => ['label' => 'Abandon (WDR)', 'short' => 'WDR'],
            'forfait' => ['label' => 'Forfait / absent (DNS)', 'short' => 'DNS'],
            'disqualification' => ['label' => 'Disqualification (DSQ)', 'short' => 'DSQ'],
        ],
        // Poomsae (World Taekwondo) : catégories d'âge en individuel, puis en paire mixte et
        // en équipe (3 du même sexe).
        'forms' => [
            'label' => 'Poomsae',
            'individuel' => [
                'Cadets' => [12, 14], 'Juniors' => [15, 17], 'Seniors -30' => [18, 30], 'Seniors -40' => [31, 40],
                'Seniors -50' => [41, 50], 'Seniors -60' => [51, 60], 'Seniors -65' => [61, 65], 'Seniors +65' => [66, null],
            ],
            'collectif' => ['Cadets' => [12, 14], 'Juniors' => [15, 17], 'Seniors -30' => [18, 30], 'Seniors +30' => [31, null]],
        ],
        'presets' => [
            'Cadets' => [
                'age_min' => 12, 'age_max' => 14,
                'M' => [33, 37, 41, 45, 49, 53, 57, 61, 65, null],
                'F' => [29, 33, 37, 41, 44, 47, 51, 55, 59, null],
            ],
            'Juniors' => [
                'age_min' => 15, 'age_max' => 17,
                'M' => [45, 48, 51, 55, 59, 63, 68, 73, 78, null],
                'F' => [42, 44, 46, 49, 52, 55, 59, 63, 68, null],
            ],
            'Seniors' => [
                'age_min' => 18, 'age_max' => null,
                'M' => [54, 58, 63, 68, 74, 80, 87, null],
                'F' => [46, 49, 53, 57, 62, 67, 73, null],
            ],
            // Les 4 catégories des Jeux olympiques, à la place des 8 ci-dessus si le
            // règlement de la compétition le prévoit.
            'Seniors olympiques' => [
                'age_min' => 18, 'age_max' => null,
                'M' => [58, 68, 80, null],
                'F' => [49, 57, 67, null],
            ],
        ],
    ],

    'karate' => [
        'label' => 'Karaté (WKF)',
        'corners' => [
            1 => ['name' => 'Rouge (Aka)', 'short' => 'Aka', 'color' => '#b91c1c'],
            2 => ['name' => 'Bleu (Ao)', 'short' => 'Ao', 'color' => '#1d4ed8'],
        ],
        'color_grade' => 'Kyu',
        'bronze' => 'deux',
        'tolerance_g' => 0,
        'score_example' => '5-3',
        'chrono' => ['round' => 180, 'rest' => 0, 'rounds' => 1],
        'forms' => [
            'label' => 'Kata',
            'individuel' => ['Cadets' => [14, 15], 'Juniors' => [16, 17], 'Seniors' => [18, null]],
            'collectif' => ['Cadets' => [14, 15], 'Juniors' => [16, 17], 'Seniors' => [18, null]],
        ],
        'presets' => [
            'Cadets' => [
                'age_min' => 14, 'age_max' => 15,
                'M' => [52, 57, 63, 70, null],
                'F' => [47, 54, null],
            ],
            'Juniors' => [
                'age_min' => 16, 'age_max' => 17,
                'M' => [55, 61, 68, 76, null],
                'F' => [48, 53, 59, 66, null],
            ],
            'Seniors' => [
                'age_min' => 18, 'age_max' => null,
                'M' => [60, 67, 75, 84, null],
                'F' => [50, 55, 61, 68, null],
            ],
        ],
    ],

    'kyokushin' => [
        'label' => 'Karaté Kyokushin',
        'corners' => [
            1 => ['name' => 'Rouge (Aka)', 'short' => 'Aka', 'color' => '#b91c1c'],
            2 => ['name' => 'Blanc (Shiro)', 'short' => 'Shiro', 'color' => '#64748b'],
        ],
        'color_grade' => 'Kyu',
        'bronze' => 'match',
        'tolerance_g' => 0,
        'score_example' => 'Ippon',
        'chrono' => ['round' => 180, 'rest' => 0, 'rounds' => 1],
        'forms' => ['label' => 'Kata', 'individuel' => [], 'collectif' => []],
        'presets' => [],
    ],

    'judo' => [
        'label' => 'Judo',
        'corners' => [
            1 => ['name' => 'Blanc', 'short' => 'Blanc', 'color' => '#64748b'],
            2 => ['name' => 'Bleu', 'short' => 'Bleu', 'color' => '#1d4ed8'],
        ],
        'color_grade' => 'Kyu',
        'bronze' => 'deux',
        'tolerance_g' => 0,
        'score_example' => 'Ippon',
        'chrono' => ['round' => 240, 'rest' => 0, 'rounds' => 1],
        'forms' => ['label' => 'Kata', 'individuel' => [], 'collectif' => []],
        'presets' => [
            'Cadets' => [
                'age_min' => 15, 'age_max' => 17,
                'M' => [50, 55, 60, 66, 73, 81, 90, null],
                'F' => [40, 44, 48, 52, 57, 63, 70, null],
            ],
            'Seniors' => [
                'age_min' => 18, 'age_max' => null,
                'M' => [60, 66, 73, 81, 90, 100, null],
                'F' => [48, 52, 57, 63, 70, 78, null],
            ],
        ],
    ],

    'autre' => [
        'label' => 'Autre discipline',
        'corners' => [
            1 => ['name' => 'Bleu', 'short' => 'Bleu', 'color' => '#1d4ed8'],
            2 => ['name' => 'Rouge', 'short' => 'Rouge', 'color' => '#b91c1c'],
        ],
        'color_grade' => 'Kyu',
        'bronze' => 'deux',
        'tolerance_g' => 0,
        'score_example' => '2-1',
        'chrono' => ['round' => 120, 'rest' => 60, 'rounds' => 3],
        'presets' => [],
    ],
];
