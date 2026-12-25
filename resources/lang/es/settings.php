<?php

// The settings on the page Byteprint: ext-network::settings.<key>.label and .help.
return [
    'way' => [
        'label' => 'Cómo llega un proxy a los servidores del mismo nodo',
        'help' => 'La primera forma sirve con la red que Wings crea por sí mismo. Elige la segunda si "enable_icc" está desactivado en los ajustes de Wings o si usa una red tuya.',
        'options' => [
            'name' => 'Por el nombre del contenedor (recomendado)',
            'port' => 'Por el puerto en el nodo',
        ],
    ],
    'gateway' => [
        'label' => 'Dirección del nodo dentro de la red de Wings',
        'help' => '"docker.network.interface" en el config.yml de Wings. Por ahí se llega a los puertos de 127.0.0.1. Tiene que ser la misma en todos los nodos con proxies.',
    ],
    'ask' => [
        'label' => 'Mostrar cuántas personas están conectadas',
        'help' => 'El panel pregunta a los servidores en marcha en su puerto de juego, como hace la lista de servidores del juego.',
    ],
    'private' => [
        'label' => 'Los usuarios pueden pasar a un puerto privado un servidor que está detrás de su proxy',
        'help' => 'Recibe una asignación libre con la dirección 127.0.0.1 del mismo nodo y devuelve la pública. Los administradores siempre pueden hacerlo.',
    ],
];
