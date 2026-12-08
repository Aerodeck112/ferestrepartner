<?php

/*
 * Options of the joinery configurator (Faza 9). Everything here comes from the company's own site content:
 *  - systems: the profile systems that have a product page (the page path links the option to its details);
 *  - colours: the "Culori" page; glazing / glass features: the "Sticla" page; accessories: the accessory and shading pages.
 * No prices, no technical values: the configurator qualifies a project, the offer is made by a person.
 * Stored values are the keys; labels live in lang/{locale}/configurator.php.
 */
return [
    'max_items' => 30,

    // element kinds: allowed materials, sash count range, opening types per sash, drawing style
    'kinds' => [
        'window' => ['materials' => ['pvc', 'alu'], 'sashes' => [1, 4], 'default_sashes' => 2, 'openings' => ['fixed', 'turn_left', 'turn_right', 'tilt_turn_left', 'tilt_turn_right', 'tilt'], 'size' => [1200, 1400]],
        'balcony_door' => ['materials' => ['pvc', 'alu'], 'sashes' => [1, 3], 'default_sashes' => 1, 'openings' => ['fixed', 'turn_left', 'turn_right', 'tilt_turn_left', 'tilt_turn_right'], 'size' => [900, 2200]],
        'entrance_door' => ['materials' => ['pvc', 'alu'], 'sashes' => [1, 3], 'default_sashes' => 1, 'openings' => ['fixed', 'turn_left', 'turn_right'], 'size' => [1000, 2200]],
        'sliding_door' => ['materials' => ['pvc', 'alu'], 'sashes' => [2, 4], 'default_sashes' => 2, 'openings' => ['fixed', 'slide_left', 'slide_right'], 'size' => [3000, 2300]],
        'folding_door' => ['materials' => ['alu'], 'sashes' => [3, 7], 'default_sashes' => 4, 'openings' => ['fold'], 'size' => [3600, 2300]],
        'pivot_door' => ['materials' => ['alu'], 'sashes' => [1, 1], 'default_sashes' => 1, 'openings' => ['pivot'], 'size' => [1400, 2600]],
    ],

    'materials' => ['pvc', 'alu'],

    // only for sliding doors (types presented on the site)
    'sliding_types' => [
        'hst' => ['materials' => ['pvc', 'alu']],
        'inline' => ['materials' => ['pvc']],
        'tilt_slide' => ['materials' => ['pvc']],
        'coplanar' => ['materials' => ['alu']],
    ],

    // profile systems with a product page on the site; "unsure" (recommend one) is always offered
    'systems' => [
        'salamander_ge76' => ['label' => 'Salamander greenEvolution 76', 'material' => 'pvc', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-din-pvc/ferestre/salamander-greenevolution76'],
        'salamander_be82' => ['label' => 'Salamander bluEvolution 82', 'material' => 'pvc', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-din-pvc/ferestre/salamander-bluevolution-82'],
        'salamander_be82alu' => ['label' => 'Salamander bluEvolution 82 ALU', 'material' => 'pvc', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-din-pvc/ferestre/salamander-bluevolution-82-alu'],
        'salamander_be92' => ['label' => 'Salamander bluEvolution 92', 'material' => 'pvc', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-din-pvc/ferestre/salamander-bluevolution-92'],
        'salamander_greta' => ['label' => 'Salamander Greta', 'material' => 'pvc', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-din-pvc/ferestre/salamander-greta'],
        'aluprof_mb79si' => ['label' => 'Aluprof MB-79 SI', 'material' => 'alu', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-aluminiu/ferestre-din-aluminiu/sistem-aluprof/aluprof-mb79-si'],
        'aluprof_mb86nsi' => ['label' => 'Aluprof MB-86N SI', 'material' => 'alu', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-aluminiu/ferestre-din-aluminiu/sistem-aluprof/aluprof-mb86n-si'],
        'reynaers_cs77' => ['label' => 'Reynaers CS 77', 'material' => 'alu', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-aluminiu/ferestre-din-aluminiu/sistem-reynaers/reynaers-cs77'],
        'reynaers_ml8' => ['label' => 'Reynaers MasterLine 8', 'material' => 'alu', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-aluminiu/ferestre-din-aluminiu/sistem-reynaers/reynaers-masterline-8'],
        'reynaers_sl38' => ['label' => 'Reynaers SlimLine 38', 'material' => 'alu', 'kinds' => ['window', 'balcony_door'], 'page' => 'tamplarie-aluminiu/ferestre-din-aluminiu/sistem-reynaers/reynaers-slimline-38'],
        'aluprof_mb77hs' => ['label' => 'Aluprof MB-77HS', 'material' => 'alu', 'kinds' => ['sliding_door'], 'page' => 'usi-culisante-de-aluminiu/aluprof-mb77hs'],
        'reynaers_masterpatio' => ['label' => 'Reynaers MasterPatio', 'material' => 'alu', 'kinds' => ['sliding_door'], 'page' => 'usi-culisante-de-aluminiu/reynaers-masterpatio'],
        'cortizo_4200' => ['label' => 'Cortizo 4200', 'material' => 'alu', 'kinds' => ['sliding_door'], 'page' => 'usi-culisante-de-aluminiu/cortizo-4200-cu-bariera-termica'],
    ],

    // swatch colours are only a hint on screen (the real foil/RAL shade is shown in the showroom)
    'colors' => [
        'white' => '#f4f4f1',
        'anthracite' => '#383e42',
        'black' => '#1f2224',
        'golden_oak' => '#a8682f',
        'nussbaum' => '#6b4228',
        'mooreiche' => '#4a3b2f',
        'other' => null,
        'unsure' => null,
    ],

    'glazing' => ['double', 'triple', 'unsure'],
    'glass_features' => ['solar', 'safety', 'acoustic'],

    'accessories' => ['insect_screen', 'inner_sill', 'outer_sill', 'vent_grille', 'roller_shutter', 'raffstore', 'shutters', 'interior_blinds'],

    'client_types' => ['private', 'company', 'builder', 'architect', 'developer', 'distributor', 'international'],
    'timelines' => ['asap', 'm1_3', 'm3_6', 'm6_plus', 'unsure'],
    'countries' => ['RO', 'MD', 'HU', 'BG', 'AT', 'DE', 'IT', 'ES', 'FR', 'BE', 'NL', 'GB', 'OTHER'],

    'limits' => ['width' => [200, 12000], 'height' => [200, 6000], 'qty' => [1, 500]],
];
