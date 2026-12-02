<?php

namespace App\View\Components\Shell;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

/**
 * The header's notification center: the 10 latest database notifications and the unread count.
 * A notification's data may carry `message` (the text) and `url` (where it links).
 */
class NotificationCenter extends Component
{
    public const LIMIT = 10;

    /** @var Collection<int, array{message: string, url: ?string, unread: bool, when: string, at: string}> */
    public Collection $items;

    public int $unread;

    public function __construct(Request $request)
    {
        $user = $request->user();

        $this->unread = $user->unreadNotifications()->count();
        $this->items = $user->notifications()->limit(self::LIMIT)->get()
            ->map(fn (DatabaseNotification $n) => [
                'message' => (string) ($n->data['message'] ?? $n->data['title'] ?? 'New notification'),
                'url' => self::safeUrl($n->data['url'] ?? null),
                'unread' => $n->unread(),
                'when' => $n->created_at?->diffForHumans() ?? '',
                'at' => $n->created_at?->toIso8601String() ?? '',
            ]);
    }

    /**
     * Keeps a notification link only if it stays in this app: a relative path ("/services/1", not "//host")
     * or an http(s) URL on the app's own host. Anything else (javascript:, data:, other hosts) is dropped,
     * and the item renders without a link.
     */
    public static function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return null; // whitespace, control characters or backslashes can disguise a scheme or host
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? null : $url;
        }

        $parts = parse_url($url);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! is_string($appHost)) {
            return null;
        }

        $isWeb = in_array(strtolower($parts['scheme']), ['http', 'https'], true);

        return $isWeb && strcasecmp($parts['host'], $appHost) === 0 ? $url : null;
    }

    public function render(): View
    {
        return view('components.shell.notification-center');
    }
}
