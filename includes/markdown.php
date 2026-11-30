<?php
/**
 * Безопасный markdown для статей RELink.
 */
function relink_markdown_to_html($markdown) {
    $text = str_replace(["\r\n", "\r"], "\n", (string)$markdown);
    $text = str_replace("\t", '    ', $text);
    $parts = preg_split('/(```[\s\S]*?```)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = '';
    foreach ($parts as $part) {
        if ($part === '') {
            continue;
        }
        if (preg_match('/^```([a-zA-Z0-9_-]*)\n?([\s\S]*?)```$/', $part, $m)) {
            $code = htmlspecialchars(rtrim($m[2], "\n"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= '<pre class="rl-md-pre"><code>' . $code . '</code></pre>';
            continue;
        }
        $html .= relink_markdown_blocks($part);
    }
    return $html;
}

function relink_markdown_blocks($text) {
    $lines = explode("\n", $text);
    $out = '';
    $para = [];
    $listType = '';
    $listItems = [];
    $quote = [];
    $flushPara = function () use (&$out, &$para) {
        if (!$para) {
            return;
        }
        $chunk = trim(implode("\n", $para));
        $para = [];
        if ($chunk === '') {
            return;
        }
        $inner = relink_markdown_inline(str_replace("\n", ' ', $chunk));
        if (preg_match('#^<figure[\s>]#', $inner) && preg_match('#</figure>$#', $inner)) {
            $out .= $inner;
            return;
        }
        $out .= '<p>' . $inner . '</p>';
    };
    $flushList = function () use (&$out, &$listType, &$listItems) {
        if (!$listItems) {
            return;
        }
        $tag = $listType === 'ol' ? 'ol' : 'ul';
        $out .= '<' . $tag . '>';
        foreach ($listItems as $item) {
            $out .= '<li>' . relink_markdown_inline($item) . '</li>';
        }
        $out .= '</' . $tag . '>';
        $listItems = [];
        $listType = '';
    };
    $flushQuote = function () use (&$out, &$quote) {
        if (!$quote) {
            return;
        }
        $out .= '<blockquote><p>' . relink_markdown_inline(trim(implode(' ', $quote))) . '</p></blockquote>';
        $quote = [];
    };

    foreach ($lines as $line) {
        $trim = rtrim($line);
        if (preg_match('/^[-*]{3,}$/', trim($trim))) {
            $flushPara();
            $flushList();
            $flushQuote();
            $out .= '<hr>';
            continue;
        }
        if (preg_match('/^(#{1,6})\s+(.+)$/', $trim, $m)) {
            $flushPara();
            $flushList();
            $flushQuote();
            $level = strlen($m[1]);
            $out .= '<h' . $level . '>' . relink_markdown_inline(trim($m[2])) . '</h' . $level . '>';
            continue;
        }
        if (preg_match('/^>\s?(.*)$/', $trim, $m)) {
            $flushPara();
            $flushList();
            $quote[] = $m[1];
            continue;
        }
        if (preg_match('/^[-*+]\s+(.+)$/', $trim, $m)) {
            $flushPara();
            $flushQuote();
            if ($listType && $listType !== 'ul') {
                $flushList();
            }
            $listType = 'ul';
            $listItems[] = $m[1];
            continue;
        }
        if (preg_match('/^\d+\.\s+(.+)$/', $trim, $m)) {
            $flushPara();
            $flushQuote();
            if ($listType && $listType !== 'ol') {
                $flushList();
            }
            $listType = 'ol';
            $listItems[] = $m[1];
            continue;
        }
        if (trim($trim) === '') {
            $flushPara();
            $flushList();
            $flushQuote();
            continue;
        }
        $flushList();
        $flushQuote();
        $para[] = $trim;
    }
    $flushPara();
    $flushList();
    $flushQuote();
    return $out;
}

function relink_markdown_inline($text) {
    $text = htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $placeholders = [];
    $store = function ($html) use (&$placeholders) {
        $key = "\x1A" . count($placeholders) . "\x1A";
        $placeholders[$key] = $html;
        return $key;
    };
    $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function ($m) use ($store) {
        $src = relink_markdown_safe_url(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
        if ($src === '') {
            return $m[0];
        }
        $alt = $m[1];
        $img = '<figure class="rl-md-fig"><img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="' . $alt . '" loading="lazy">';
        if ($alt !== '') {
            $img .= '<figcaption>' . $alt . '</figcaption>';
        }
        $img .= '</figure>';
        return $store($img);
    }, $text);
    $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) use ($store) {
        $href = relink_markdown_safe_url(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
        if ($href === '') {
            return $m[0];
        }
        return $store('<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" rel="noopener noreferrer" target="_blank">' . $m[1] . '</a>');
    }, $text);
    $text = preg_replace('/`([^`]+)`/', '<code class="rl-md-code">$1</code>', $text);
    $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
    $text = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $text);
    $text = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $text);
    $text = preg_replace('/_([^_]+)_/', '<em>$1</em>', $text);
    $text = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $text);
    return strtr($text, $placeholders);
}

function relink_markdown_safe_url($url) {
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
        return $url;
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    return '';
}
