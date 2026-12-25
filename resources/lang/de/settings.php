<?php

// The settings on the page Byteprint: ext-network::settings.<key>.label and .help.
return [
    'way' => [
        'label' => 'Wie ein Proxy Server auf demselben Node erreicht',
        'help' => 'Der erste Weg passt zu dem Netzwerk, das Wings selbst anlegt. Nimm den zweiten, wenn "enable_icc" in den Einstellungen von Wings aus ist oder Wings ein eigenes Netzwerk von dir nutzt.',
        'options' => [
            'name' => 'Über den Namen des Containers (empfohlen)',
            'port' => 'Über den Port auf dem Node',
        ],
    ],
    'gateway' => [
        'label' => 'Adresse des Nodes im Netzwerk von Wings',
        'help' => '"docker.network.interface" in der config.yml von Wings. Darüber sind Ports auf 127.0.0.1 erreichbar. Sie muss auf allen Nodes mit Proxys gleich sein.',
    ],
    'ask' => [
        'label' => 'Zeigen, wie viele Leute online sind',
        'help' => 'Das Panel fragt die laufenden Server an ihrem Spielport, so wie es die Serverliste des Spiels tut.',
    ],
    'private' => [
        'label' => 'Nutzer dürfen einen Server hinter ihrem Proxy auf einen privaten Port legen',
        'help' => 'Er bekommt eine freie Allocation mit der Adresse 127.0.0.1 vom selben Node und gibt seine öffentliche zurück. Administratoren dürfen das immer.',
    ],
];
