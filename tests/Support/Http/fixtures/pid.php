<?php

declare(strict_types=1);

// Para LocalServer: dice qué proceso atiende en este puerto. Así sabe que quien responde es el servidor
// que él arrancó y no otro programa que ocupó el puerto antes.
echo getmypid();
