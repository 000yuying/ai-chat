<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | OpenAI Models
    |--------------------------------------------------------------------------
    */
    'chat_model'      => env('AI_CHAT_MODEL', 'gpt-4.1-nano'),
    'embedding_model' => env('AI_EMBEDDING_MODEL', 'text-embedding-3-small'),

    /*
    |--------------------------------------------------------------------------
    | Identity Anchor — wraps every system prompt (HEAD + constitution + TAIL)
    | Override in config to customise anchor text without changing source code.
    |--------------------------------------------------------------------------
    */
    'identity_anchor_head' => env('AI_IDENTITY_ANCHOR_HEAD', ''),
    'identity_anchor_tail' => env('AI_IDENTITY_ANCHOR_TAIL', ''),

];
