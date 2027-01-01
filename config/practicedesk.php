<?php

return [
    // Product name, shown only where a firm's own brand is not known.
    'name' => env('PRODUCT_NAME', 'PracticeDesk'),
    // Show "Powered by" under a firm's brand on the sign-in page.
    'powered_by' => env('SHOW_POWERED_BY', true),
    'default_color' => '#0B4F5C',
    // Time that is not for a client. Counts towards hours worked, not towards client hours.
    'internal' => ['admin' => 'Administration', 'training' => 'Training', 'bizdev' => 'Business development', 'leave' => 'Leave and holidays'],
    'stages' => ['planning' => 'Planning', 'fieldwork' => 'Fieldwork', 'review' => 'Review', 'complete' => 'Complete'],
    'roles' => ['partner' => 'Partner', 'manager' => 'Manager', 'staff' => 'Staff'],
    // Each firm adds its own OpenAI key in Settings. There is no shared key.
    'ai' => ['url' => rtrim(env('AI_URL', 'https://api.openai.com/v1'), '/'), 'model' => env('AI_MODEL', 'gpt-6.1-terra')],
    'demo' => env('DEMO_MODE', false),
];
