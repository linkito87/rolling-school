<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Iconos del panel: un único juego, de trazo, dibujado en línea (la CSP no deja cargar fuentes de iconos).
 * En las vistas: @icon('plus'). Cada verbo lleva siempre el mismo icono (ver CLAUDE.md).
 */
class Icons
{
    private const PATHS = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'x' => '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
        'pencil' => '<path d="M4 20h4L19.5 8.5l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
        'trash' => '<path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 12.5h9l1-12.5M10 11v5M14 11v5"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 7.5l8.5 6 8.5-6"/>',
        'megaphone' => '<path d="M3.5 10v4h3l8 4.5v-13l-8 4.5h-3z"/><path d="M18 9a4.2 4.2 0 0 1 0 6"/>',
        'download' => '<path d="M12 4v11M7.5 10.5L12 15l4.5-4.5M5 19.5h14"/>',
        'upload' => '<path d="M12 15V4M7.5 8.5L12 4l4.5 4.5M5 19.5h14"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
        'undo' => '<path d="M8 5L4 9l4 4"/><path d="M4 9h10a5.5 5.5 0 0 1 0 11h-3"/>',
        'play' => '<path d="M7.5 5l11 7-11 7V5z"/>',
        'pause' => '<path d="M8.5 5v14M15.5 5v14"/>',
        'ban' => '<circle cx="12" cy="12" r="8.5"/><path d="M6 6l12 12"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'euro' => '<path d="M18.5 6.5a7 7 0 1 0 0 11M4 10.5h9.5M4 13.5h9.5"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/>',
        'repeat' => '<path d="M17 3.5l3 3-3 3"/><path d="M4 11V9a2.5 2.5 0 0 1 2.5-2.5H20M7 20.5l-3-3 3-3"/><path d="M20 13v2a2.5 2.5 0 0 1-2.5 2.5H4"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'calendar-x' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M9.8 13.2l4.4 4.4M14.2 13.2l-4.4 4.4"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'badge' => '<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10.8" r="2"/><path d="M5.8 16a3.3 3.3 0 0 1 6.4 0M14.5 10h3.5M14.5 13.5h3.5"/>',
        'tag' => '<path d="M3.5 11.5v-7a1 1 0 0 1 1-1h7l9 9-8 8-9-9z"/><circle cx="8" cy="8" r="1.2"/>',
        'percent' => '<path d="M19 5L5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
        'card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6.5 15h4"/>',
        'list-check' => '<path d="M11 6.5h9.5M11 12h9.5M11 17.5h9.5M3.5 6.5L5 8l2.5-3M3.5 12L5 13.5l2.5-3M3.5 17.5L5 19l2.5-3"/>',
        'home' => '<path d="M3.5 11L12 3.5l8.5 7.5"/><path d="M5.5 9.5V20h13V9.5M10 20v-5.5h4V20"/>',
        'chart' => '<path d="M5 20V11M10.5 20V4.5M16 20v-6.5M21 20H3"/>',
        'sliders' => '<path d="M4 7h9M19 7h1M4 17h1M11 17h9"/><circle cx="16" cy="7" r="2.5"/><circle cx="8" cy="17" r="2.5"/>',
        'activity' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'phone' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
        'logout' => '<path d="M10 4.5H5.5v15H10M15 8l4 4-4 4M19 12H9.5"/>',
        'external' => '<path d="M14 4.5h5.5V10M19.5 4.5L11 13M18 14v5.5H4.5V6H10"/>',
        'user' => '<circle cx="12" cy="8" r="3.8"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/>',
        'alert' => '<path d="M12 4.5l8.5 15h-17l8.5-15z"/><path d="M12 10.5v4M12 17.2v.1"/>',
        'chevron-left' => '<path d="M14.5 6l-6 6 6 6"/>',
        'chevron-right' => '<path d="M9.5 6l6 6-6 6"/>',
    ];

    public static function svg(string $name): HtmlString
    {
        $paths = self::PATHS[$name] ?? self::PATHS['check'];

        return new HtmlString('<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'.$paths.'</svg>');
    }

    public static function names(): array
    {
        return array_keys(self::PATHS);
    }
}
