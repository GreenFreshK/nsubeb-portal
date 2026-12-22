<?php

// AI services KEMIS can choose from at /configuration/ai. All speak the same chat format, so adding one is one
// entry here. The address is fixed in code on purpose: a key must never be sent to an address typed into a form.
// "model" is only the suggestion shown first; the live list comes from the service and KEMIS may pick any model on it.
// Keys are only in .env. AI_PROVIDER with AI_MODEL and AI_API_KEY is enough for one service; a second one gets its own key line.
return [
    // Used until KEMIS chooses a service on the page.
    'env' => ['provider' => env('AI_PROVIDER'), 'model' => env('AI_MODEL'), 'key' => env('AI_API_KEY')],
    'providers' => [
        'groq' => ['label' => 'Groq', 'cost' => 'Free plan available', 'free' => true, 'base' => 'https://api.groq.com/openai/v1', 'model' => 'qwen/qwen3.8-27b', 'key' => env('AI_KEY_GROQ'), 'line' => 'AI_KEY_GROQ',
            'keys' => 'console.groq.com, API Keys', 'note' => 'Fast, with a free plan that has daily limits. Good for starting.'],
        'gemini' => ['label' => 'Google Gemini', 'cost' => 'Free plan available', 'free' => true, 'base' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-3.8-flash', 'key' => env('AI_KEY_GEMINI'), 'line' => 'AI_KEY_GEMINI',
            'keys' => 'aistudio.google.com, Get API key', 'note' => 'On the free plan Google may use what is sent to improve its products. Use a paid plan for real learners.'],
        'openai' => ['label' => 'OpenAI (ChatGPT)', 'cost' => 'Paid', 'free' => false, 'base' => 'https://api.openai.com/v1', 'model' => 'gpt-5.4-mini', 'key' => env('AI_KEY_OPENAI'), 'line' => 'AI_KEY_OPENAI',
            'keys' => 'platform.openai.com, API keys', 'note' => 'Paid for by use. This is the ChatGPT company\'s service for other systems; a ChatGPT subscription does not cover it.'],
    ],
];
