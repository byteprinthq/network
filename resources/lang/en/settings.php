<?php

// The settings on the page Byteprint: ext-network::settings.<key>.label and .help.
return [
    'way' => [
        'label' => 'How a proxy reaches servers on the same node',
        'help' => 'The first way works with the network Wings creates by itself. Choose the second when "enable_icc" is off in the settings of Wings, or when it uses a network of your own.',
        'options' => [
            'name' => 'By the name of the container (recommended)',
            'port' => 'By the port on the node',
        ],
    ],
    'gateway' => [
        'label' => 'Address of the node inside the network of Wings',
        'help' => '"docker.network.interface" in the config.yml of Wings. Ports on 127.0.0.1 are reached there. It has to be the same on all nodes with proxies.',
    ],
    'ask' => [
        'label' => 'Show how many people are on',
        'help' => 'The panel asks the running servers at their game port, like the server list of the game does.',
    ],
    'private' => [
        'label' => 'People may move a server behind their proxy to a private port',
        'help' => 'It gets a free allocation with the address 127.0.0.1 from the same node and gives its public one back. Administrators may always do this.',
    ],
];
