<?php

// The settings on the page Byteprint: ext-network::settings.<key>.label and .help.
return [
    'way' => [
        'label' => 'Comment un proxy atteint les serveurs du même nœud',
        'help' => 'La première façon convient au réseau que Wings crée lui-même. Choisissez la seconde si "enable_icc" est désactivé dans les réglages de Wings, ou si Wings utilise un réseau à vous.',
        'options' => [
            'name' => 'Par le nom du conteneur (recommandé)',
            'port' => 'Par le port sur le nœud',
        ],
    ],
    'gateway' => [
        'label' => 'Adresse du nœud dans le réseau de Wings',
        'help' => '"docker.network.interface" dans le fichier config.yml de Wings. Les ports sur 127.0.0.1 y sont joignables. Elle doit être la même sur tous les nœuds qui ont des proxys.',
    ],
    'ask' => [
        'label' => 'Afficher combien de personnes sont connectées',
        'help' => 'Le panneau interroge les serveurs en marche sur leur port de jeu, comme le fait la liste des serveurs du jeu.',
    ],
    'private' => [
        'label' => 'Les utilisateurs peuvent placer un serveur derrière leur proxy sur un port privé',
        'help' => 'Il reçoit une allocation libre du même nœud avec l’adresse 127.0.0.1 et rend son allocation publique. Les administrateurs peuvent toujours le faire.',
    ],
];
