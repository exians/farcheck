<?php

return [
    'environments' => [
        '*' => [
            'supervisor-1' => [
                'maxProcesses' => 2,
                'tries' => 3,
            ],
        ],
    ],
];
