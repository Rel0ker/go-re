<?php
function renderHostedPage($short_code, array $linkInfo, $isBot = false, array $opts = []) {
    $kind = $linkInfo['kind'] ?? 'photo';
    $photos = listMediaFiles($short_code);
    $meta = hostedResolveMeta($short_code, $linkInfo);
    $metaTags = renderMetaTagsHtml($meta);
    $brand = htmlspecialchars(defined('SITE_BRAND') ? SITE_BRAND : 'RELink', ENT_QUOTES, 'UTF-8');
    $publicUrl = htmlspecialchars(getPublicShortUrl($short_code), ENT_QUOTES, 'UTF-8');
    header('X-Relink-Kind: ' . preg_replace('/[^a-z]/', '', (string)$kind));
    $title = htmlspecialchars($meta['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $canEdit = !empty($opts['edit']) || (function_exists('canEditHostedPage') && canEditHostedPage($short_code));

    header('Content-Type: text/html; charset=utf-8');
    if (!empty($opts['secret']) || $canEdit) {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
    } else {
        header('Cache-Control: public, max-age=120');
    }
    if ($kind === 'article') {
        renderArticlePageHtml($short_code, $linkInfo, $photos, $metaTags, $brand, $publicUrl, $title, $opts);
    } elseif ($kind === 'story' || count($photos) > 1) {
        renderStoryPageHtml($short_code, $linkInfo, $photos, $metaTags, $brand, $publicUrl, $title, $isBot);
    } else {
        renderPhotoPageHtml($short_code, $linkInfo, $photos, $metaTags, $brand, $publicUrl, $title);
    }
    exit;
}

function relink_photo_src($short_code, array $photo) {
    return htmlspecialchars(getPublicPhotoPath($short_code, $photo['photo_code'], $photo['ext']), ENT_QUOTES, 'UTF-8');
}

function renderPhotoPageHtml($short_code, array $link, array $photos, $metaTags, $brand, $publicUrl, $title) {
    $photo = $photos[0] ?? null;
    $src = $photo ? relink_photo_src($short_code, $photo) : '';
    $directRaw = $photo ? getPublicPhotoUrl($short_code, $photo['photo_code'], $photo['ext']) : '';
    $direct = htmlspecialchars($directRaw, ENT_QUOTES, 'UTF-8');
    $directJs = json_encode($directRaw, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
    $w = (int)($photo['width'] ?? 0);
    $h = (int)($photo['height'] ?? 0);
    $bytes = $photo ? (int)$photo['size_bytes'] : 0;
    if ($bytes >= 1048576) {
        $sizeLabel = round($bytes / 1048576, 1) . ' МБ';
    } elseif ($bytes >= 1024) {
        $sizeLabel = (int)round($bytes / 1024) . ' КБ';
    } elseif ($bytes > 0) {
        $sizeLabel = $bytes . ' Б';
    } else {
        $sizeLabel = '';
    }
    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {$metaTags}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-neutral-950 text-white min-h-screen antialiased">
    <div class="max-w-5xl mx-auto px-4 py-8">
        <div class="flex items-center justify-between mb-6 text-sm text-neutral-500">
            <a href="/" class="hover:text-white transition">{$brand}</a>
            <span class="font-mono text-xs">{$publicUrl}</span>
        </div>
        <h1 class="text-2xl font-semibold mb-4">{$title}</h1>
HTML;
    if ($src) {
        echo '<figure class="rounded-3xl overflow-hidden border border-white/10 bg-black shadow-2xl">'
            . '<img src="' . $src . '" alt="' . $title . '" class="w-full h-auto max-h-[86vh] object-contain mx-auto" width="' . $w . '" height="' . $h . '">'
            . '</figure>';
        echo '<div class="mt-4 flex flex-wrap gap-3 text-sm">';
        echo '<a href="' . $direct . '" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500" download>Скачать оригинал</a>';
        echo '<button type="button" class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/15" onclick=\'navigator.clipboard.writeText(' . $directJs . ')\'>Копировать прямую ссылку</button>';
        if ($sizeLabel !== '') {
            echo '<span class="px-4 py-2 text-neutral-500">' . $w . '×' . $h . ' · ' . $sizeLabel . ' · без сжатия</span>';
        }
        echo '</div>';
    } else {
        echo '<p class="text-neutral-400">Фото ещё нет или срок хранения истёк.</p>';
    }
    echo '</div></body></html>';
}

function renderStoryPageHtml($short_code, array $link, array $photos, $metaTags, $brand, $publicUrl, $title, $isBot) {
    $frames = [];
    foreach ($photos as $photo) {
        $frames[] = [
            'src' => getPublicPhotoPath($short_code, $photo['photo_code'], $photo['ext']),
            'w' => (int)$photo['width'],
            'h' => (int)$photo['height'],
        ];
    }
    $json = json_encode($frames, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $count = count($frames);
    $firstSrc = htmlspecialchars($frames[0]['src'] ?? '', ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    {$metaTags}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin:0; background:#050505; color:#fff; font-family: ui-sans-serif, system-ui, sans-serif; min-height:100dvh; }
        .stage { min-height:100dvh; display:flex; align-items:center; justify-content:center; padding: 18px 12px 28px; }
        .phone { width:min(420px, 100%); aspect-ratio: 9 / 16; max-height: 92dvh; background:#000; border-radius: 28px; overflow:hidden; position:relative; box-shadow: 0 30px 80px rgba(0,0,0,.55), 0 0 0 1px rgba(255,255,255,.08); }
        .bars { position:absolute; left:10px; right:10px; top:10px; z-index:5; display:flex; gap:4px; }
        .bars i { flex:1; height:3px; border-radius:99px; background:rgba(255,255,255,.25); overflow:hidden; }
        .bars i b { display:block; height:100%; width:0; background:#fff; }
        .bars i.is-done b { width:100%; }
        .bars i.is-on b { width:var(--p, 0%); }
        img.frame { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
        .hit { position:absolute; top:0; bottom:0; width:42%; z-index:4; }
        .hit.l { left:0; } .hit.r { right:0; }
        .top { position:absolute; left:14px; right:14px; top:22px; z-index:5; display:flex; justify-content:space-between; align-items:center; font-size:13px; text-shadow:0 1px 8px #000; }
        .top a { color:#fff; text-decoration:none; opacity:.9; }
        .bot { position:absolute; left:14px; right:14px; bottom:16px; z-index:5; font-size:12px; color:rgba(255,255,255,.8); }
    </style>
</head>
<body>
    <div class="stage">
        <div class="phone" id="story">
            <div class="bars" id="bars"></div>
            <div class="top"><a href="/">{$brand}</a><span>{$count} кадр(ов)</span></div>
            <img class="frame" id="frame" alt="{$title}" src="{$firstSrc}">
            <div class="hit l" id="prev"></div>
            <div class="hit r" id="next"></div>
            <div class="bot">{$title}<div style="opacity:.6;margin-top:4px">{$publicUrl}</div></div>
        </div>
    </div>
    <script>
        const frames = {$json};
        const dur = 5200;
        let i = 0, started = 0, raf = 0, paused = false;
        const img = document.getElementById('frame');
        const bars = document.getElementById('bars');
        bars.innerHTML = frames.map(() => '<i><b></b></i>').join('');
        function paint(p) {
            [...bars.children].forEach((el, idx) => {
                el.className = idx < i ? 'is-done' : (idx === i ? 'is-on' : '');
                el.querySelector('b').style.setProperty('--p', (idx === i ? (p * 100) : (idx < i ? 100 : 0)) + '%');
                if (idx === i) el.querySelector('b').style.width = (p * 100) + '%';
                else el.querySelector('b').style.width = idx < i ? '100%' : '0';
            });
        }
        function show(n) {
            i = (n + frames.length) % frames.length;
            img.src = frames[i].src;
            started = performance.now();
            paint(0);
        }
        function tick(now) {
            if (!paused) {
                const p = Math.min(1, (now - started) / dur);
                paint(p);
                if (p >= 1) show(i + 1);
            }
            raf = requestAnimationFrame(tick);
        }
        show(0);
        raf = requestAnimationFrame(tick);
        document.getElementById('next').onclick = () => show(i + 1);
        document.getElementById('prev').onclick = () => show(i - 1);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') show(i + 1);
            if (e.key === 'ArrowLeft') show(i - 1);
        });
    </script>
</body>
</html>
HTML;
}

function renderArticlePageHtml($short_code, array $link, array $photos, $metaTags, $brand, $publicUrl, $title, array $opts = []) {
    $author = htmlspecialchars((string)($link['page_author'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $body = relink_markdown_to_html($link['page_content'] ?? '');
    $by = $author !== '' ? $author : $brand;
    $canEdit = !empty($opts['edit']) || (function_exists('canEditHostedPage') && canEditHostedPage($short_code));
    $viaSecret = !empty($opts['secret']);
    $robots = ($canEdit || $viaSecret) ? '<meta name="robots" content="noindex, nofollow">' : '';
    $titleAttr = htmlspecialchars((string)($link['page_title'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $codeJs = json_encode((string)$short_code, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $editNotice = '';
    if ($viaSecret) {
        $editNotice = '<div class="note">Это секретная ссылка для правок. Не публикуй её — по ней статью можно менять 180 дней.</div>';
    }
    $editor = '';
    if ($canEdit) {
        $hiddenEd = $viaSecret ? '' : ' hidden';
        $editor = <<<HTML
<form id="artEdit" class="ed"{$hiddenEd}>
    <input id="artTitle" class="ed-title" maxlength="140" value="{$titleAttr}" placeholder="Заголовок">
    <input id="artAuthor" class="ed-author" maxlength="80" value="{$author}" placeholder="Ваше имя">
    <div id="artBody" class="ed-body" contenteditable="true" data-placeholder="Текст статьи…">{$body}</div>
    <input type="file" id="artFiles" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
    <div class="bar">
        <button type="button" id="artPick">+ Фото</button>
        <span id="artStatus"></span>
        <button type="submit" id="artSave">Сохранить</button>
    </div>
</form>
HTML;
    }
    $readHidden = ($canEdit && $viaSecret) ? ' hidden' : '';
    $editBtn = ($canEdit && !$viaSecret)
        ? '<p class="edit-link"><button type="button" id="artStart">Изменить</button></p>'
        : '';
    $read = <<<HTML
        <div id="artRead"{$readHidden}>
        {$editBtn}
        <h1>{$title}</h1>
        <div class="meta">{$by} · статья на go-re.ru</div>
        <article>{$body}</article>
        </div>
HTML;
    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b1220">
    {$robots}
    {$metaTags}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin:0; background:#0b1220; color:#e5e7eb; font-family: "Iowan Old Style", "Palatino Linotype", Palatino, Georgia, serif; }
        .wrap { max-width: 720px; margin: 0 auto; padding: 28px 22px 96px; }
        .brand { font-family: ui-sans-serif, system-ui, sans-serif; font-size: 13px; color:#9ca3af; text-decoration:none; }
        .brand:hover { color:#fff; }
        h1, .ed-title { font-size: clamp(32px, 6vw, 48px); line-height: 1.15; font-weight: 700; margin: 28px 0 12px; color:#f4f4f5; }
        .meta, .ed-author { font-family: ui-sans-serif, system-ui, sans-serif; color:#9ca3af; font-size: 14px; margin-bottom: 36px; }
        article p { font-size: 20px; line-height: 1.7; margin: 0 0 1.1em; color:#d4d4d8; }
        article h2 { font-size: 30px; margin: 1.6em 0 .5em; color:#f4f4f5; }
        article h3 { font-size: 24px; margin: 1.4em 0 .4em; color:#f4f4f5; }
        article a { color:#60a5fa; }
        article blockquote { margin: 1.4em 0; padding: 0 0 0 18px; border-left: 3px solid #374151; color:#9ca3af; font-style: italic; }
        article ul, article ol { font-size: 20px; line-height: 1.65; padding-left: 1.2em; color:#d4d4d8; }
        article img { width: 100%; height: auto; border-radius: 14px; display:block; }
        .rl-md-fig { margin: 1.6em 0; }
        .rl-md-fig figcaption { font-family: ui-sans-serif, system-ui, sans-serif; font-size: 13px; color:#9ca3af; margin-top: 8px; text-align:center; }
        .rl-md-pre { background:#111827; color:#f5f5f4; padding: 16px 18px; border-radius: 12px; overflow:auto; font-size: 14px; border:1px solid rgba(255,255,255,.06); }
        .rl-md-code { background:#1f2937; padding: .1em .35em; border-radius: 6px; font-size: .85em; }
        hr { border:0; border-top:1px solid #1f2937; margin: 2em 0; }
        footer { margin-top: 56px; font-family: ui-sans-serif, system-ui, sans-serif; font-size: 12px; color:#6b7280; }
        .note { font-family: ui-sans-serif, system-ui, sans-serif; font-size: 13px; color:#fbbf24; background: rgba(251,191,36,.08); border: 1px solid rgba(251,191,36,.2); border-radius: 12px; padding: 12px 14px; margin: 18px 0 8px; }
        .ed-title, .ed-author, .ed-body {
            width: 100%; border: 0; outline: none; background: transparent; color: inherit;
            font: inherit; display: block; resize: none; box-shadow: none; padding: 0;
        }
        .ed-title::placeholder, .ed-author::placeholder, .ed-body::placeholder { color: #4b5563; }
        .ed-body { font-size: 20px; line-height: 1.7; color:#d4d4d8; min-height: 48vh; margin: 0; }
        .ed-body:empty:before { content: attr(data-placeholder); color:#4b5563; }
        .ed-body img, .ed-body .rl-md-fig img { width:100%; height:auto; border-radius:14px; display:block; }
        .ed-body .rl-md-fig { margin: 1.4em 0; }
        .bar {
            position: sticky; bottom: 0; display: flex; align-items: center; gap: 14px;
            padding: 16px 0 10px; margin-top: 28px;
            background: linear-gradient(180deg, rgba(11,18,32,0), #0b1220 36%);
            font-family: ui-sans-serif, system-ui, sans-serif;
        }
        .bar button { border: 0; background: transparent; color: #9ca3af; font-size: 14px; cursor: pointer; padding: 0; }
        .bar button:hover { color: #fff; }
        #artSave { margin-left: auto; background: #3b82f6; color: #fff; padding: 8px 16px; border-radius: 18px; font-weight: 600; }
        #artStatus { font-size: 13px; color: #9ca3af; }
        .edit-link { font-family: ui-sans-serif, system-ui, sans-serif; margin: 18px 0 0; }
        .edit-link button { border:0; background:transparent; color:#60a5fa; font-size:13px; cursor:pointer; padding:0; }
        .edit-link button:hover { color:#fff; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
    <div class="wrap">
        <a class="brand" href="/">{$brand}</a>
        {$editNotice}
        {$read}
        {$editor}
        <footer>{$publicUrl}</footer>
    </div>
HTML;
    if ($canEdit) {
        relink_article_editor_script();
        echo <<<HTML
<script>
(function () {
    const form = document.getElementById('artEdit');
    const body = document.getElementById('artBody');
    RelinkArt.bind(body, document.getElementById('artFiles'), document.getElementById('artPick'));
    const start = document.getElementById('artStart');
    if (start) {
        start.addEventListener('click', function () {
            document.getElementById('artRead').hidden = true;
            form.hidden = false;
            document.getElementById('artTitle').focus();
        });
    }
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const status = document.getElementById('artStatus');
        const btn = document.getElementById('artSave');
        status.textContent = 'Сохраняю…';
        btn.disabled = true;
        const packed = RelinkArt.pack(body);
        const data = new FormData();
        data.append('action', 'save_publish');
        data.append('short_code', {$codeJs});
        data.append('title', document.getElementById('artTitle').value);
        data.append('author', document.getElementById('artAuthor').value);
        data.append('content', packed.content);
        packed.files.forEach(function (f) { data.append('files[]', f); });
        try {
            const res = await fetch('/', { method: 'POST', body: data, credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) throw new Error(json.error || 'Ошибка');
            status.textContent = 'Сохранено';
        } catch (err) {
            status.textContent = err.message;
        }
        btn.disabled = false;
    });
})();
</script>
HTML;
    }
    echo '</body></html>';
}

function relink_article_editor_script() {
    echo <<<'JS'
<script>
window.RelinkArt = {
    bind: function (root, fileInput, pickBtn) {
        const pending = [];
        function insertNode(node) {
            root.focus();
            const sel = window.getSelection();
            let range;
            if (sel && sel.rangeCount && root.contains(sel.anchorNode)) {
                range = sel.getRangeAt(0);
            } else {
                range = document.createRange();
                range.selectNodeContents(root);
                range.collapse(false);
            }
            range.deleteContents();
            range.insertNode(node);
            const p = document.createElement('p');
            p.appendChild(document.createElement('br'));
            if (node.parentNode) node.parentNode.insertBefore(p, node.nextSibling);
            const caret = document.createRange();
            caret.setStart(p, 0);
            caret.collapse(true);
            sel.removeAllRanges();
            sel.addRange(caret);
        }
        function addFiles(list) {
            Array.from(list || []).forEach(function (f) {
                if (!f || !f.type || f.type.indexOf('image/') !== 0) return;
                if (f.size > 18 * 1024 * 1024) {
                    alert(f.name + ' больше 18 МБ');
                    return;
                }
                const i = pending.length;
                pending.push(f);
                const fig = document.createElement('figure');
                fig.className = 'rl-md-fig';
                const img = document.createElement('img');
                img.src = URL.createObjectURL(f);
                img.alt = '';
                img.setAttribute('data-blob', String(i));
                fig.appendChild(img);
                insertNode(fig);
            });
        }
        if (pickBtn && fileInput) {
            pickBtn.addEventListener('click', function () { fileInput.click(); });
            fileInput.addEventListener('change', function () {
                addFiles(fileInput.files);
                fileInput.value = '';
            });
        }
        root.addEventListener('paste', function (e) {
            const items = e.clipboardData && e.clipboardData.items;
            if (!items) return;
            const files = [];
            for (let i = 0; i < items.length; i++) {
                if (items[i].type.indexOf('image/') === 0) {
                    const f = items[i].getAsFile();
                    if (f) files.push(f);
                }
            }
            if (files.length) {
                e.preventDefault();
                addFiles(files);
            }
        });
        root.addEventListener('dragover', function (e) { e.preventDefault(); });
        root.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
            e.preventDefault();
            addFiles(e.dataTransfer.files);
        });
        root._relinkPending = pending;
        return pending;
    },
    pack: function (root) {
        const pending = root._relinkPending || [];
        const files = [];
        const clone = root.cloneNode(true);
        clone.querySelectorAll('img[data-blob]').forEach(function (img) {
            const file = pending[parseInt(img.getAttribute('data-blob'), 10)];
            if (!file) {
                img.remove();
                return;
            }
            img.setAttribute('data-blob', String(files.length));
            files.push(file);
        });
        return { content: RelinkArt.toMarkdown(clone), files: files };
    },
    toMarkdown: function (root) {
        function textOf(n) { return (n.textContent || '').replace(/\u00a0/g, ' '); }
        function imgMd(el) {
            const img = el.tagName === 'IMG' ? el : el.querySelector('img');
            if (!img) return '';
            const cap = el.querySelector && el.querySelector('figcaption');
            const alt = (img.getAttribute('alt') || (cap ? cap.textContent.trim() : '')).replace(/]/g, '');
            if (img.hasAttribute('data-blob')) {
                return '\n\n![' + alt + '](blob:' + img.getAttribute('data-blob') + ')\n\n';
            }
            const src = img.getAttribute('src') || '';
            if (!src || src.indexOf('blob:') === 0) return '\n\n';
            return '\n\n![' + alt + '](' + src + ')\n\n';
        }
        function inline(node) {
            let out = '';
            node.childNodes.forEach(function (ch) {
                if (ch.nodeType === 3) { out += ch.nodeValue.replace(/\u00a0/g, ' '); return; }
                if (ch.nodeType !== 1) return;
                const t = ch.tagName.toLowerCase();
                if (t === 'br') out += '\n';
                else if (t === 'strong' || t === 'b') out += '**' + inline(ch) + '**';
                else if (t === 'em' || t === 'i') out += '*' + inline(ch) + '*';
                else if (t === 'code') out += '`' + textOf(ch) + '`';
                else if (t === 'a') out += '[' + inline(ch) + '](' + (ch.getAttribute('href') || '') + ')';
                else if (t === 'img' || t === 'figure') out += imgMd(ch);
                else out += inline(ch);
            });
            return out;
        }
        function block(node) {
            let out = '';
            node.childNodes.forEach(function (ch) {
                if (ch.nodeType === 3) {
                    const t = ch.nodeValue.replace(/\u00a0/g, ' ').trim();
                    if (t) out += t + '\n\n';
                    return;
                }
                if (ch.nodeType !== 1) return;
                const t = ch.tagName.toLowerCase();
                if (t === 'h1') out += '# ' + inline(ch).trim() + '\n\n';
                else if (t === 'h2') out += '## ' + inline(ch).trim() + '\n\n';
                else if (t === 'h3') out += '### ' + inline(ch).trim() + '\n\n';
                else if (t === 'blockquote') out += '> ' + inline(ch).trim().replace(/\n/g, '\n> ') + '\n\n';
                else if (t === 'pre') out += '```\n' + textOf(ch).replace(/\n$/, '') + '\n```\n\n';
                else if (t === 'ul') {
                    ch.querySelectorAll(':scope > li').forEach(function (li) { out += '- ' + inline(li).trim() + '\n'; });
                    out += '\n';
                } else if (t === 'ol') {
                    let n = 1;
                    ch.querySelectorAll(':scope > li').forEach(function (li) { out += (n++) + '. ' + inline(li).trim() + '\n'; });
                    out += '\n';
                } else if (t === 'hr') out += '---\n\n';
                else if (t === 'figure' || t === 'img') out += imgMd(ch);
                else if (t === 'p' || t === 'div') {
                    if (ch.querySelector('img, figure')) out += block(ch);
                    else {
                        const line = inline(ch).trim();
                        if (line) out += line + '\n\n';
                    }
                } else out += block(ch);
            });
            return out;
        }
        return block(root).replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    }
};
</script>
JS;
}
