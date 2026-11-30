<?php
function relink_publish_home_tabs() {
    ?>
<style>
    .rl-tabs {
        position: relative;
        display: flex;
        gap: 0;
        padding: 4px;
        margin-bottom: 22px;
        border-radius: 999px;
        background: rgba(7, 11, 22, .55);
        border: 1px solid rgba(255,255,255,.1);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.07);
        backdrop-filter: blur(18px) saturate(140%);
        -webkit-backdrop-filter: blur(18px) saturate(140%);
    }
    .rl-tab-glider {
        position: absolute;
        top: 0;
        left: 0;
        box-sizing: border-box;
        border: 0;
        border-radius: 999px;
        background: linear-gradient(180deg, rgba(255,255,255,.14), rgba(255,255,255,.05));
        box-shadow: inset 0 1px 0 rgba(255,255,255,.2), inset 0 0 0 1px rgba(255,255,255,.1);
        pointer-events: none;
        z-index: 0;
        opacity: 0;
        transition: transform .42s cubic-bezier(.22,1,.36,1), width .42s cubic-bezier(.22,1,.36,1), height .42s cubic-bezier(.22,1,.36,1), opacity .2s ease;
    }
    .rl-tab-glider.is-ready { opacity: 1; }
    .rl-tab {
        position: relative;
        z-index: 1;
        flex: 1 1 0;
        min-width: 0;
        text-align: center;
        padding: 9px 10px;
        border-radius: 999px;
        font-size: 13px;
        line-height: 1.2;
        font-weight: 600;
        color: #9ca3af;
        cursor: pointer;
        border: 0;
        background: transparent;
        transition: color .28s ease;
    }
    .rl-tab.is-on { color: #fff; }
    .rl-tab:hover { color: #e5e7eb; }
    .rl-drop { border:1.5px dashed #4b5563; border-radius:18px; padding:22px; text-align:center; background:#111827; cursor:pointer; transition:.15s; }
    .rl-drop.is-over { border-color:#60a5fa; background:rgba(37,99,235,.12); }
    .rl-thumbs { display:grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap:8px; margin-top:12px; }
    .rl-thumbs figure { margin:0; position:relative; aspect-ratio:1; border-radius:12px; overflow:hidden; background:#0b1220; }
    .rl-thumbs img { width:100%; height:100%; object-fit:cover; display:block; }
    .rl-thumbs button { position:absolute; top:4px; right:4px; width:22px; height:22px; border:0; border-radius:99px; background:rgba(0,0,0,.7); color:#fff; cursor:pointer; }

    #rlHomeHeading {
        overflow: hidden;
        max-height: 140px;
        opacity: 1;
        transition: opacity .35s ease, max-height .45s cubic-bezier(.22,1,.36,1), margin .45s ease, padding .45s ease;
    }
    body.rl-mode-photo #rlHomeHeading,
    body.rl-mode-article #rlHomeHeading {
        opacity: 0;
        max-height: 0;
        margin: 0 !important;
        padding: 0 !important;
        pointer-events: none;
    }
    #rlCreateCard {
        transition: background-color .5s ease, border-color .5s ease, padding .5s cubic-bezier(.22,1,.36,1), box-shadow .5s ease;
    }
    #rlHomeHeader h1,
    #rlHomeHeader { transition: font-size .45s cubic-bezier(.22,1,.36,1), margin .45s ease, color .35s ease; }
    .rl-home-tagline, .rl-home-admin {
        overflow: hidden;
        max-height: 80px;
        opacity: 1;
        transition: opacity .3s ease, max-height .4s ease, margin .4s ease;
    }
    #rlHomeFooter {
        padding-bottom: 8px;
        overflow: visible;
    }

    .rl-stage { position: relative; overflow: hidden; transition: height .48s cubic-bezier(.22,1,.36,1); }
    .rl-pane {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        position: absolute;
        left: 0; right: 0; top: 0;
        transform: translate3d(36px, 12px, 0) scale(.985);
        filter: blur(8px);
        transition:
            opacity .42s cubic-bezier(.22,1,.36,1),
            transform .5s cubic-bezier(.22,1,.36,1),
            filter .4s ease,
            visibility 0s linear .42s;
    }
    .rl-pane.is-on {
        position: relative;
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
        filter: none;
        transition-delay: 0s;
        z-index: 1;
    }
    .rl-pane.is-on:not(.is-from-left):not(.is-from-right):not(.is-leave-left):not(.is-leave-right) {
        transform: none;
    }
    .rl-pane.is-from-left { transform: translate3d(-40px, 10px, 0) scale(.985); }
    .rl-pane.is-from-right { transform: translate3d(40px, 10px, 0) scale(.985); }
    .rl-pane.is-leave-left { transform: translate3d(-32px, 8px, 0) scale(.98); filter: blur(10px); }
    .rl-pane.is-leave-right { transform: translate3d(32px, 8px, 0) scale(.98); filter: blur(10px); }

    body.rl-mode-article .container { max-width: 760px; }
    body.rl-mode-article #rlHomeMain { max-width: none; }
    body.rl-mode-article #rlHomeHeader { margin-bottom: 22px; }
    body.rl-mode-article #rlHomeHeader h1 {
        font-size: 1.35rem !important;
        color: #e5e7eb;
        margin-bottom: 0 !important;
    }
    body.rl-mode-article .rl-home-tagline,
    body.rl-mode-article .rl-home-admin,
    body.rl-mode-article #rlHomeFooter {
        opacity: 0;
        max-height: 0;
        margin: 0 !important;
        pointer-events: none;
    }
    body.rl-mode-article #rlCreateCard {
        background: rgba(17, 24, 39, .45);
        border-color: rgba(255,255,255,.08);
        padding: 22px 22px 16px;
    }
    .rl-tele-title,
    .rl-tele-author,
    .rl-tele-body,
    .rl-tele-alias {
        width: 100%;
        border: 0;
        outline: none;
        background: transparent;
        box-shadow: none;
        resize: none;
        font-family: "Iowan Old Style", "Palatino Linotype", Palatino, Georgia, "Times New Roman", serif;
    }
    .rl-tele-title {
        display: block;
        font-size: 42px;
        line-height: 1.15;
        font-weight: 700;
        color: #f4f4f5;
        padding: 8px 0 0;
        margin: 0 0 8px;
    }
    .rl-tele-title::placeholder { color: #4b5563; font-weight: 500; }
    .rl-tele-author {
        display: block;
        font-size: 16px;
        color: #9ca3af;
        padding: 0;
        margin: 0 0 28px;
    }
    .rl-tele-author::placeholder { color: #4b5563; }
    .rl-tele-body {
        display: block;
        font-size: 20px;
        line-height: 1.7;
        color: #d4d4d8;
        min-height: 52vh;
        padding: 0;
        margin: 0;
        outline: none;
    }
    .rl-tele-body:empty:before { content: attr(data-placeholder); color: #4b5563; pointer-events: none; }
    .rl-tele-body img, .rl-tele-body .rl-md-fig img { width: 100%; height: auto; border-radius: 14px; display: block; }
    .rl-tele-body .rl-md-fig { margin: 1.4em 0; }
    .rl-tele-tools {
        position: sticky;
        bottom: 0;
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 16px 0 4px;
        margin-top: 28px;
        background: linear-gradient(180deg, rgba(17,24,39,0) 0%, rgba(17,24,39,.92) 32%);
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }
    .rl-tele-tools button,
    .rl-tele-pick {
        border: 0;
        background: transparent;
        color: #9ca3af;
        font-size: 14px;
        cursor: pointer;
        padding: 0;
    }
    .rl-tele-tools button:hover,
    .rl-tele-pick:hover { color: #fff; }
    .rl-tele-publish {
        margin-left: auto;
        background: #3b82f6 !important;
        color: #fff !important;
        padding: 8px 16px !important;
        border-radius: 18px;
        font-weight: 600;
    }
    .rl-tele-publish:hover { filter: brightness(1.08); }
    .rl-tele-alias {
        max-width: 140px;
        font-size: 13px;
        color: #9ca3af;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }
    .rl-tele-status { font-size: 13px; color: #9ca3af; min-height: 1em; }
    body.rl-mode-article .rl-thumbs {
        grid-template-columns: repeat(auto-fill, minmax(72px, 1fr));
        margin: 8px 0 0;
    }
    body.rl-mode-article .rl-thumbs figure { border-radius: 8px; background: #0b1220; }
    .rl-created {
        background: rgba(34,197,94,.1);
        border: 1px solid rgba(34,197,94,.28);
        color: #fff;
        border-radius: 12px;
        padding: 18px;
        margin-bottom: 18px;
    }
    @media (max-width: 640px) {
        .rl-tele-title { font-size: 32px; }
        .rl-tele-body { font-size: 18px; min-height: 44vh; }
    }
    @media (prefers-reduced-motion: reduce) {
        .rl-pane, .rl-tab-glider, #rlCreateCard, #rlHomeHeading, #rlHomeHeader, #rlHomeHeader h1,
        .rl-home-tagline, .rl-home-admin, #rlHomeFooter, .rl-stage {
            transition: none !important;
        }
        .rl-pane { filter: none !important; transform: none !important; }
    }
</style>
<div class="rl-tabs" id="rlTabs">
    <span class="rl-tab-glider" id="rlTabGlider" aria-hidden="true"></span>
    <button type="button" class="rl-tab is-on" data-tab="url">Ссылка</button>
    <button type="button" class="rl-tab" data-tab="photo">Фото</button>
    <button type="button" class="rl-tab" data-tab="article">Статья</button>
</div>
<div class="rl-stage" id="rlStage">
<div id="rlPhotoPane" class="rl-pane space-y-4">
    <div class="rl-drop" id="rlDrop">
        <input type="file" id="rlFiles" accept="image/jpeg,image/png,image/gif,image/webp" multiple class="hidden">
        <p class="text-white font-medium">Перетащи фото или нажми, чтобы выбрать</p>
        <p class="text-xs text-gray-400 mt-2">Оригинал до 18 МБ · jpeg/png/gif/webp · 1 год. Два и больше кадра — сразу история.</p>
    </div>
    <div id="rlKindHint" class="hidden text-sm text-sky-300"></div>
    <div class="rl-thumbs" id="rlThumbs"></div>
    <label class="block">
        <span class="text-xs text-gray-400 mb-1 block">Подпись (необязательно)</span>
        <input id="rlPhotoTitle" class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl text-white" maxlength="140" placeholder="Лето 2026">
    </label>
    <label class="block">
        <span class="text-xs text-gray-400 mb-1 block">Алиас</span>
        <input id="rlPhotoAlias" class="w-full px-4 py-3 bg-gray-700 border border-gray-600 rounded-xl text-white" maxlength="20" placeholder="необязательно">
    </label>
    <button type="button" id="rlPhotoBtn" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3.5 px-6 rounded-xl transition">Загрузить и получить ссылку</button>
    <p id="rlPhotoStatus" class="text-xs text-gray-500 min-h-[1rem]"></p>
</div>
<div id="rlArticlePane" class="rl-pane">
    <input id="rlArtTitle" class="rl-tele-title" maxlength="140" placeholder="Заголовок" autocomplete="off">
    <input id="rlArtAuthor" class="rl-tele-author" maxlength="80" placeholder="Ваше имя" autocomplete="name">
    <div id="rlArtBody" class="rl-tele-body" contenteditable="true" data-placeholder="Ваша история…"></div>
    <input type="file" id="rlArtFiles" accept="image/jpeg,image/png,image/gif,image/webp" multiple class="hidden">
    <div class="rl-tele-tools">
        <button type="button" class="rl-tele-pick" id="rlArtPick">+ Фото</button>
        <input id="rlArtAlias" class="rl-tele-alias" maxlength="20" placeholder="алиас" autocomplete="off">
        <p id="rlArtStatus" class="rl-tele-status"></p>
        <button type="button" id="rlArtBtn" class="rl-tele-publish">Опубликовать</button>
    </div>
</div>
</div>
<?php relink_article_editor_script(); ?>
<script>
(function () {
    function ready(fn) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    }
    ready(function () {
        const urlForm = document.getElementById('rlUrlForm') || document.querySelector('form[method="POST"]');
        const urlInput = document.getElementById('original_url');
        const tabsBar = document.getElementById('rlTabs');
        const glider = document.getElementById('rlTabGlider');
        const tabs = document.querySelectorAll('#rlTabs .rl-tab');
        const stage = document.getElementById('rlStage');
        const photoPane = document.getElementById('rlPhotoPane');
        const artPane = document.getElementById('rlArticlePane');
        const artBody = document.getElementById('rlArtBody');
        const photoFiles = [];
        RelinkArt.bind(artBody, document.getElementById('rlArtFiles'), document.getElementById('rlArtPick'));
        const order = { url: 0, photo: 1, article: 2 };
        const panes = { url: urlForm, photo: photoPane, article: artPane };
        let current = 'url';
        let heightTimer = 0;

        if (urlForm && stage && urlForm.parentNode !== stage) {
            urlForm.classList.add('rl-pane', 'is-on');
            stage.insertBefore(urlForm, stage.firstChild);
        }

        function syncGlider() {
            const on = tabsBar.querySelector('.rl-tab.is-on');
            if (!on || !glider) return;
            glider.style.width = on.offsetWidth + 'px';
            glider.style.height = on.offsetHeight + 'px';
            glider.style.transform = 'translate(' + on.offsetLeft + 'px, ' + on.offsetTop + 'px)';
            glider.classList.add('is-ready');
        }
        function setStageHeight(px) {
            if (!stage) return;
            stage.style.height = px + 'px';
        }
        function showTab(id) {
            if (!panes[id] || id === current) {
                tabs.forEach(function (t) { t.classList.toggle('is-on', t.getAttribute('data-tab') === id); });
                syncGlider();
                return;
            }
            const dir = order[id] > order[current] ? 1 : -1;
            const outgoing = panes[current];
            const incoming = panes[id];
            current = id;
            tabs.forEach(function (t) { t.classList.toggle('is-on', t.getAttribute('data-tab') === id); });
            document.body.classList.toggle('rl-mode-photo', id === 'photo');
            document.body.classList.toggle('rl-mode-article', id === 'article');
            if (urlInput) urlInput.required = (id === 'url');
            syncGlider();

            const from = outgoing && outgoing.classList.contains('is-on') ? outgoing.offsetHeight : (stage ? stage.offsetHeight : 0);
            if (stage && from) setStageHeight(from);

            if (outgoing) {
                outgoing.classList.remove('is-on', 'is-from-left', 'is-from-right');
                outgoing.classList.add(dir > 0 ? 'is-leave-left' : 'is-leave-right');
            }
            incoming.classList.remove('is-leave-left', 'is-leave-right', 'is-on');
            incoming.classList.add(dir > 0 ? 'is-from-right' : 'is-from-left');
            incoming.offsetHeight;
            requestAnimationFrame(function () {
                incoming.classList.add('is-on');
                requestAnimationFrame(function () {
                    incoming.classList.remove('is-from-left', 'is-from-right');
                    if (id === 'article') artBody.focus();
                    const nextH = incoming.offsetHeight;
                    if (stage && nextH) setStageHeight(nextH);
                    clearTimeout(heightTimer);
                    heightTimer = setTimeout(function () {
                        if (stage) stage.style.height = '';
                        if (outgoing) outgoing.classList.remove('is-leave-left', 'is-leave-right');
                    }, 520);
                });
            });
            if (id === 'article') {
                setTimeout(function () {
                    if (!document.getElementById('rlArtTitle').value) document.getElementById('rlArtTitle').focus();
                }, 280);
            }
        }
        tabs.forEach(function (btn) {
            btn.addEventListener('click', function () { showTab(btn.getAttribute('data-tab')); });
        });
        window.addEventListener('resize', syncGlider);
        if (window.ResizeObserver) new ResizeObserver(syncGlider).observe(tabsBar);
        requestAnimationFrame(function () { requestAnimationFrame(syncGlider); });

        function thumbs(box, list, onRemove) {
            box.innerHTML = '';
            list.forEach(function (file, i) {
                const fig = document.createElement('figure');
                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                const x = document.createElement('button');
                x.type = 'button';
                x.textContent = '×';
                x.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); onRemove(i); });
                fig.appendChild(img);
                fig.appendChild(x);
                box.appendChild(fig);
            });
        }
        function bindDrop(zone, input, list, render) {
            zone.addEventListener('click', function () { input.click(); });
            ['dragenter', 'dragover'].forEach(function (ev) {
                zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-over'); });
            });
            ['dragleave', 'drop'].forEach(function (ev) {
                zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('is-over'); });
            });
            zone.addEventListener('drop', function (e) {
                addFiles(list, e.dataTransfer.files, render);
            });
            input.addEventListener('change', function () {
                addFiles(list, input.files, render);
                input.value = '';
            });
        }
        function addFiles(list, files, render) {
            Array.from(files || []).forEach(function (f) {
                if (!f.type || f.type.indexOf('image/') !== 0) return;
                if (f.size > 18 * 1024 * 1024) {
                    alert(f.name + ' больше 18 МБ');
                    return;
                }
                if (list.length >= 20) return;
                list.push(f);
            });
            render();
        }
        function photoRender() {
            thumbs(document.getElementById('rlThumbs'), photoFiles, function (i) {
                photoFiles.splice(i, 1);
                photoRender();
            });
            const hint = document.getElementById('rlKindHint');
            if (photoFiles.length > 1) {
                hint.classList.remove('hidden');
                hint.textContent = 'Тип: история · ' + photoFiles.length + ' кадра. Ссылка откроет просмотр как сторис.';
                showTab('photo');
            } else {
                hint.classList.add('hidden');
            }
        }
        bindDrop(document.getElementById('rlDrop'), document.getElementById('rlFiles'), photoFiles, photoRender);

        async function publish(mode, files, extra, statusEl, btn) {
            if (btn.disabled) return;
            statusEl.textContent = 'Публикую…';
            btn.disabled = true;
            const body = new FormData();
            body.append('action', 'create_publish');
            body.append('mode', mode);
            Object.keys(extra).forEach(function (k) { body.append(k, extra[k]); });
            files.forEach(function (f) { body.append('files[]', f); });
            try {
                const res = await fetch(window.location.pathname || 'index.php', { method: 'POST', body: body, credentials: 'same-origin' });
                const data = await res.json();
                if (!data.success) throw new Error(data.error || 'Ошибка');
                statusEl.textContent = '';
                showCreated(data);
            } catch (e) {
                statusEl.textContent = e.message;
            }
            btn.disabled = false;
        }
        function showCreated(data) {
            const box = document.createElement('div');
            box.className = document.body.classList.contains('rl-mode-article')
                ? 'rl-created'
                : 'bg-green-500/10 border border-green-500/30 p-6 rounded-xl mb-6';
            const url = data.url || (window.location.origin + '/' + data.short_code);
            const editUrl = data.kind === 'article' ? (data.edit_url || '') : '';
            const kind = data.kind === 'story' ? 'история' : (data.kind === 'article' ? 'статья' : 'фото');
            box.innerHTML = '<div class="font-medium text-sm mb-3">' + (document.body.classList.contains('rl-mode-article') ? 'Опубликовано' : 'Готово · ' + kind) + '</div>'
                + '<p class="text-xs mb-1" style="opacity:.65">Короткая ссылка</p>'
                + '<p class="font-mono text-blue-400 break-all mb-3">' + url + '</p>'
                + (editUrl ? '<p class="text-xs mb-1" style="color:#fbbf24">Секретная ссылка для правок · 180 дней. Не публикуй.</p>'
                    + '<p class="font-mono text-amber-200/90 break-all mb-4 text-sm">' + editUrl + '</p>' : '')
                + '<div class="flex gap-3"><a class="flex-1 text-center bg-blue-600 hover:bg-blue-500 text-white py-2.5 rounded-lg text-sm" href="' + url + '">Открыть</a>'
                + '<button type="button" class="flex-1 bg-gray-700 hover:bg-gray-600 text-white py-2.5 rounded-lg text-sm" data-copy="' + (editUrl || url) + '">'
                + (editUrl ? 'Копировать правки' : 'Копировать') + '</button></div>';
            const card = document.getElementById('rlCreateCard') || document.querySelector('.bg-gray-800.border.border-gray-700.rounded-2xl.p-8.mb-8');
            const tabsEl = document.getElementById('rlTabs');
            if (card && tabsEl) card.insertBefore(box, tabsEl);
            else if (card) card.insertBefore(box, card.firstChild);
            box.querySelector('[data-copy]').addEventListener('click', function () {
                navigator.clipboard.writeText(this.getAttribute('data-copy'));
            });
            photoFiles.length = 0; photoRender();
            artBody.innerHTML = '';
            if (artBody._relinkPending) artBody._relinkPending.length = 0;
        }

        document.getElementById('rlPhotoBtn').addEventListener('click', function () {
            publish('photo', photoFiles, {
                title: document.getElementById('rlPhotoTitle').value,
                custom_alias: document.getElementById('rlPhotoAlias').value
            }, document.getElementById('rlPhotoStatus'), this);
        });
        document.getElementById('rlArtBtn').addEventListener('click', function () {
            const packed = RelinkArt.pack(artBody);
            publish('article', packed.files, {
                title: document.getElementById('rlArtTitle').value,
                author: document.getElementById('rlArtAuthor').value,
                content: packed.content,
                custom_alias: document.getElementById('rlArtAlias').value
            }, document.getElementById('rlArtStatus'), this);
        });
    });
})();
</script>
    <?php
}
