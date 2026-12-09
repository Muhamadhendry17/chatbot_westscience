<?php

return [
    'coalesce_window_ms' => (int) env('CHATBOT_COALESCE_WINDOW_MS', 2000),
    'typing_delay' => (bool) env('CHATBOT_TYPING_DELAY', true),
];
