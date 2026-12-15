<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class AnalyticsPermissions
{
    public const CHAT = 'analytics-assistant.chat';
    public const EXCEL_IMPORT = 'analytics-assistant.excel-import';
    public const INTENTS_MANAGE = 'analytics-assistant.intents-manage';
    public const AI_BUDGET_VIEW = 'analytics-assistant.ai-budget-view';

    public static function ensureCan(?Authenticatable $user, string $ability): void
    {
        if ($user === null) {
            throw new AccessDeniedHttpException('Authentication required.');
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
            return;
        }

        if (Gate::forUser($user)->denies($ability)) {
            throw new AccessDeniedHttpException("Missing permission [{$ability}].");
        }
    }

    public static function can(?Authenticatable $user, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
            return true;
        }

        return Gate::forUser($user)->allows($ability);
    }
}
