<?php

namespace App\Services;

/**
 * The address to go back to after an action on a paged list: the list itself, keeping the page and filters the action
 * came from. Anything that is not that list's own address is ignored, so it can never redirect elsewhere.
 */
final class ListReturn
{
    public static function url(string $list, mixed $from): string
    {
        if (! is_string($from)) {
            return $list;
        }

        [$address, $query] = explode('?', explode('#', $from, 2)[0], 2) + [1 => ''];
        if ($address !== $list) {
            return $list;
        }

        parse_str($query, $parameters);

        return $parameters === [] ? $list : $list.'?'.http_build_query($parameters);
    }
}
