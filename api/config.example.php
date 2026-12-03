<?php
// Copy this file to api/config.php and fill in your own values.
// api/config.php is listed in .gitignore, so your passwords never reach GitHub.

return [
    // Database (XAMPP defaults: user "root", empty password)
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'fitness_website',
    'db_user' => 'root',
    'db_pass' => '',

    // AI Fitness Assistant (optional).
    // The OPENAI_API_KEY environment variable is used first if it is set.
    // Leave this empty and the rest of the app still works.
    'openai_api_key'  => '',
    'openai_model'    => 'gpt-6-luna',   // cheapest current OpenAI model; any chat model id works
    'openai_base_url' => 'https://api.openai.com/v1',
    // "none" keeps reasoning models (like gpt-6-luna) from spending the short answer on hidden thinking.
    // Set this to '' if you switch to a model that does not support reasoning_effort (e.g. gpt-4o-mini).
    'openai_reasoning_effort' => 'none',

    // Max AI requests per user per hour (this limits how much the API costs).
    'ai_requests_per_hour' => 5,
];
