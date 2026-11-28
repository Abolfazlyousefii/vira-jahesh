<?php

namespace Modules\Customers\Support;

use Modules\Customers\Models\Customer;

/**
 * Generates private, deterministic customer avatars without external requests.
 *
 * The customer ID is the seed, so an avatar remains stable after refreshes and
 * customer names are never sent to a third-party avatar service.
 */
final class CustomerAvatar
{
    private const PALETTES = [
        ['background' => '#E7F2F4', 'skin' => '#F1C6A5', 'hair' => '#34465A', 'shirt' => '#397E87'],
        ['background' => '#F1EAF5', 'skin' => '#D99F7C', 'hair' => '#4A3540', 'shirt' => '#8566A5'],
        ['background' => '#F7EEE5', 'skin' => '#E9B994', 'hair' => '#493B32', 'shirt' => '#B77B4C'],
        ['background' => '#EAF0E8', 'skin' => '#C98E6B', 'hair' => '#283B37', 'shirt' => '#668B70'],
        ['background' => '#EAF0FA', 'skin' => '#F0C9B0', 'hair' => '#39445F', 'shirt' => '#6485B8'],
        ['background' => '#F8EDEE', 'skin' => '#B9785B', 'hair' => '#342C2B', 'shirt' => '#B96F78'],
        ['background' => '#F3F0E5', 'skin' => '#E6B28E', 'hair' => '#554331', 'shirt' => '#9A8A52'],
        ['background' => '#E9F2EE', 'skin' => '#D69A78', 'hair' => '#293B40', 'shirt' => '#4D8E80'],
    ];

    public function dataUri(Customer $customer): string
    {
        $seed = hash('sha256', 'vira-customer-avatar:'.$customer->getKey());
        $palette = self::PALETTES[hexdec(substr($seed, 0, 2)) % count(self::PALETTES)];

        $svg = $customer->customer_type === 'business'
            ? $this->businessSvg($palette, $seed)
            : $this->personSvg($palette, $seed);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function personSvg(array $palette, string $seed): string
    {
        $hairstyles = [
            [
                'back' => '<path d="M14 32C12 17 20 7 32 7s20 10 18 25l-3 15H17z" fill="'.$palette['hair'].'"/>',
                'front' => '<path d="M15 27C18 12 25 10 32 10s14 4 17 17c-7-2-12-5-16-10-4 5-10 8-18 10z" fill="'.$palette['hair'].'"/>',
            ],
            [
                'back' => '<path d="M13 31C12 14 21 6 32 6s20 8 19 25l-2 20-7-4V25H22v22l-7 4z" fill="'.$palette['hair'].'"/>',
                'front' => '<path d="M16 25C18 10 26 8 32 8s14 5 16 17c-7 1-12-2-16-7-4 5-9 7-16 7z" fill="'.$palette['hair'].'"/>',
            ],
            [
                'back' => '<path d="M15 30C14 15 22 7 32 7s18 8 17 23l-3 14H18z" fill="'.$palette['hair'].'"/>',
                'front' => '<path d="M15 24C17 12 24 7 32 7c7 0 13 5 16 16-8 0-13-3-17-8-4 5-9 8-16 9z" fill="'.$palette['hair'].'"/>',
            ],
            [
                'back' => '<path d="M16 28C16 14 22 7 32 7s16 7 16 21l-3 12H19z" fill="'.$palette['hair'].'"/>',
                'front' => '<path d="M17 25C18 12 24 9 32 9s14 4 15 15c-6-1-11-3-15-8-4 5-9 8-15 9z" fill="'.$palette['hair'].'"/>',
            ],
        ];

        $style = $hairstyles[hexdec(substr($seed, 2, 2)) % count($hairstyles)];

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            .'<circle cx="32" cy="32" r="32" fill="'.$palette['background'].'"/>'
            .'<path d="M8 64c2-12 11-19 24-19s22 7 24 19" fill="'.$palette['shirt'].'"/>'
            .$style['back']
            .'<ellipse cx="32" cy="30" rx="13" ry="16" fill="'.$palette['skin'].'"/>'
            .$style['front']
            .'<path d="M25 31h2m10 0h2" stroke="#38434B" stroke-width="2" stroke-linecap="round"/>'
            .'<path d="M29 38c2 2 4 2 6 0" fill="none" stroke="#A65F58" stroke-width="1.6" stroke-linecap="round"/>'
            .'<path d="M21 51c3-4 7-6 11-6s8 2 11 6" fill="none" stroke="#FFFFFF" stroke-opacity=".35" stroke-width="2"/>'
            .'</svg>';
    }

    private function businessSvg(array $palette, string $seed): string
    {
        $accent = self::PALETTES[hexdec(substr($seed, 4, 2)) % count(self::PALETTES)]['shirt'];

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            .'<circle cx="32" cy="32" r="32" fill="'.$palette['background'].'"/>'
            .'<path d="M12 25 32 12l20 13v28H12z" fill="'.$palette['shirt'].'"/>'
            .'<path d="M9 26 32 10l23 16" fill="none" stroke="'.$palette['hair'].'" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>'
            .'<rect x="19" y="31" width="8" height="8" rx="1.5" fill="'.$palette['background'].'"/>'
            .'<rect x="37" y="31" width="8" height="8" rx="1.5" fill="'.$palette['background'].'"/>'
            .'<path d="M28 53V41h8v12" fill="'.$accent.'"/>'
            .'<path d="M12 53h40" stroke="'.$palette['hair'].'" stroke-width="2" stroke-linecap="round"/>'
            .'</svg>';
    }
}
