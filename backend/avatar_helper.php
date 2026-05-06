<?php
// ============================================================
//  avatar_helper.php — DiceBear Pixel Art Avatars
//
//  Every user gets a unique pixel-art avatar generated from
//  their user_id as seed. Same user_id = same avatar, always.
//
//  USAGE:
//    <?= avatar_img($user_id, 32, $full_name)
//    <?= avatar_img($user_id, 72, $full_name) 
//
//  The <img> fills its parent container via width/height:100%.
//  Size the CONTAINER in CSS — not the img.
//
//  FALLBACK (CDN unavailable):
//    onerror swaps to a coloured SVG initial circle — built
//    server-side as a data URI, zero network dependency.
// ============================================================

function _av_fallback(string $name, int $size): string
{
    $ch      = mb_strtoupper(mb_substr(trim($name), 0, 1) ?: '?', 'UTF-8');
    $fs      = max(10, (int)($size * 0.42));
    $palette = ['#1b5e20','#1565c0','#6a1b9a','#b71c1c','#e65100','#006064'];
    $bg      = $palette[abs(crc32($name)) % 6];
    $r       = $size / 2;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'">'
         . '<circle cx="'.$r.'" cy="'.$r.'" r="'.$r.'" fill="'.$bg.'"/>'
         . '<text x="50%" y="50%" dominant-baseline="central" text-anchor="middle" '
         . 'font-family="Arial,sans-serif" font-size="'.$fs.'" font-weight="700" fill="#fff">'
         . htmlspecialchars($ch, ENT_XML1, 'UTF-8')
         . '</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/**
 * Returns an <img> tag for a DiceBear pixel-art avatar.
 * The img uses width/height:100% — size it via the container CSS.
 *
 * @param int    $user_id  Seed — unique per account, always same avatar
 * @param int    $size     Used only for the DiceBear API size param
 * @param string $name     Full name — used for the offline fallback initial
 */
function avatar_img(int $user_id, int $size = 32, string $name = 'User'): string
{
    $src      = 'https://api.dicebear.com/9.x/thumbs/svg?seed=' . $user_id . '&size=' . $size;
    $fallback = _av_fallback($name, $size);
    $onerror  = "this.onerror=null;this.src='"
              . htmlspecialchars($fallback, ENT_QUOTES, 'UTF-8') . "';";
    $style    = 'display:block;width:100%;height:100%;'
              . 'object-fit:cover;border-radius:50%;'
              . 'image-rendering:pixelated;';
    return '<img'
         . ' src="'    . htmlspecialchars($src,  ENT_QUOTES, 'UTF-8') . '"'
         . ' alt="'    . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"'
         . ' style="'  . $style . '"'
         . ' onerror="'. $onerror . '"'
         . '>';
}

// Backwards-compatible alias used by pages that still pass avatar_data
// Now ignores avatar_data entirely — always generates from user_id
function avatar_img_from_data(
    ?string $avatar_data,
    int     $user_id,
    int     $size = 32,
    string  $name = 'User'
): string {
    return avatar_img($user_id, $size, $name);
}
?>