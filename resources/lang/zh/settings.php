<?php

// The settings on the page Byteprint: ext-network::settings.<key>.label and .help.
return [
    'way' => [
        'label' => '代理如何连接同一节点上的服务器',
        'help' => '第一种方式适用于 Wings 自己创建的网络。如果 Wings 设置中的 "enable_icc" 已关闭，或它使用你自己的网络，请选择第二种。',
        'options' => [
            'name' => '通过容器名称（推荐）',
            'port' => '通过节点上的端口',
        ],
    ],
    'gateway' => [
        'label' => '节点在 Wings 网络中的地址',
        'help' => 'Wings 的 config.yml 中的 "docker.network.interface"。通过它可以访问 127.0.0.1 上的端口。所有有代理的节点上必须相同。',
    ],
    'ask' => [
        'label' => '显示在线人数',
        'help' => '面板通过游戏端口询问正在运行的服务器，就像游戏里的服务器列表那样。',
    ],
    'private' => [
        'label' => '用户可以把代理后面的服务器移到私有端口',
        'help' => '服务器会从同一节点获得一个地址为 127.0.0.1 的空闲端口，并归还原来的公开端口。管理员始终可以这样做。',
    ],
];
