# Laravel 11, 12 & 13 Compatibility (`bolbol/analytics-assistant`)

## Why This Works on Laravel 11
Because `laravel/ai` targets Laravel 12/13, requiring it unconditionally blocks `composer update` in Laravel 11 host projects. This update makes `laravel/ai` optional (`suggest`) and adds a dual-driver intent parser:

1. **`auto` driver (default):** Automatically uses `LaravelAiSdkIntentDriver` when `laravel/ai` is installed (Laravel 12/13), and seamlessly falls back to `HttpStructuredIntentDriver` on Laravel 11.
2. **Gemini & OpenAI-Compatible Structured Output:** `HttpStructuredIntentDriver` enforces strict JSON Schema output (`responseSchema` for Gemini, `json_schema` for OpenAI/OpenRouter/Groq) via Laravel's built-in `Http` facade—zero extra Composer dependencies needed.

## Host Project `.env` Setup (Laravel 11)
```env
ANALYTICS_ASSISTANT_AI_DRIVER=auto
ANALYTICS_ASSISTANT_AI_PROVIDER=gemini
ANALYTICS_ASSISTANT_AI_MODEL=gemini-2.5-flash
ANALYTICS_ASSISTANT_AI_API_KEY=your-gemini-api-key
```
