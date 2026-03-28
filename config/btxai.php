<?php
return [
  "ai_enable" => env("AI_ENABLE", true),
  "ai_platform" => env("AI_PLATFORM", "openai"),
  "ai_model" => env("AI_MODEL", "gpt-5-nano"),
  "ai_api_key" => env("AI_API_KEY", ""),
  "ai_base_url" => env("AI_BASE_URL", "https://api.openai.com/v1"),
];
