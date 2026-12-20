<?php

namespace Modules\Core\Dashboard;

use App\Models\User;
use App\Support\ModuleAccess;
use Closure;

final class WidgetRegistry
{
    /** @var array<string, array<string, mixed>> */
    private array $definitions = [];

    public function __construct(private ModuleAccess $modules) {}

    /** @param  string|list<string>  $permission  All specified permissions are required. */
    public function register(string $key, string $title, string $module, string|array $permission, string $view, Closure $resolve, int $priority = 100, bool $defaultVisible = true): void
    {
        $this->definitions[$key] = compact('key', 'title', 'module', 'permission', 'view', 'resolve', 'priority', 'defaultVisible');
    }

    public function visibleTo(User $user): array
    {
        return collect($this->definitions)->filter(fn (array $widget) => $this->allowed($user, $widget))->sortBy('priority')->values()->all();
    }

    public function authorizeWidget(User $user, string $key): array
    {
        abort_unless(array_key_exists($key, $this->definitions), 404);

        $widget = $this->definitions[$key];
        abort_unless($this->modules->available($widget['module']), 404);
        abort_unless($this->allowed($user, $widget), 403);

        return $widget;
    }

    private function allowed(User $user, array $widget): bool
    {
        return $user->is_active && $user->can('panel.access')
            && $user->can($widget['permission'])
            && $this->modules->available($widget['module']);
    }
}
