<?php
/**
 * Редактор OG / Telegram-превью короткой ссылки
 */
if (!function_exists('relink_og_editor_markup')) {
    function relink_og_editor_markup() {
        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;
        $styles = function_exists('ogCardStyleCatalog') ? ogCardStyleCatalog() : [];
        $presets = function_exists('ogLayoutPresets') ? ogLayoutPresets() : [];
        $presetMeta = function_exists('ogLayoutPresetMeta') ? ogLayoutPresetMeta() : [];
        $brand = defined('SITE_BRAND') ? SITE_BRAND : 'RELink';
        $domain = defined('PUBLIC_DOMAIN') ? PUBLIC_DOMAIN : 'go-re.ru';
        ?>
<style>
    .og-editor-overlay { backdrop-filter: blur(14px); }
    .og-shell { background: linear-gradient(180deg, #111827 0%, #0b1220 100%); }
    .og-stage-wrap {
        position: relative;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(0,0,0,.45), 0 0 0 1px rgba(255,255,255,.06);
        user-select: none;
    }
    .og-stage {
        position: relative;
        width: 100%;
        aspect-ratio: 1200 / 630;
        overflow: hidden;
        cursor: default;
    }
    .og-stage.is-dragging { cursor: grabbing; }
    .og-stage-grid {
        display: none;
        position: absolute; inset: 0; pointer-events: none; z-index: 2;
        background-image:
            linear-gradient(to right, rgba(255,255,255,.07) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(255,255,255,.07) 1px, transparent 1px);
        background-size: 5% 5%;
    }
    .og-stage.is-dragging .og-stage-grid { display: block; }
    .og-el {
        position: absolute;
        padding: 0;
        border-radius: 8px;
        cursor: grab;
        z-index: 3;
        line-height: 1.2;
        text-shadow: 0 2px 16px rgba(0,0,0,.35);
        border: 1px solid transparent;
        box-sizing: border-box;
    }
    .og-el:hover { border-color: rgba(255,255,255,.18); }
    .og-el.is-active {
        border-color: rgba(96,165,250,.85);
        box-shadow: 0 0 0 3px rgba(59,130,246,.28);
        z-index: 5;
        cursor: grabbing;
    }
    .og-el[data-el="brand"],
    .og-el[data-el="title"],
    .og-el[data-el="desc"],
    .og-el[data-el="domain"] { font-weight: 700; overflow: hidden; }
    .og-el[data-el="desc"] { font-weight: 500; opacity: .92; }
    .og-el-media {
        max-width: none;
        overflow: hidden;
        background: rgba(2,6,23,.2);
        box-shadow: 0 12px 40px rgba(0,0,0,.35);
    }
    .og-el-media img { width: 100%; height: 100%; object-fit: contain; object-position: top left; display: block; pointer-events: none; }
    .og-el[data-el="photo"] { border-radius: 28px; }
    .og-el[data-el="photo"].is-cover img { object-fit: cover; object-position: center; }
    .og-el[data-el="logo"] {
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 10px 30px rgba(0,0,0,.28);
    }
    .og-el[data-el="logo"] img { object-fit: contain; padding: 12%; background: #fff; }
    .og-resize {
        display: none;
        position: absolute;
        right: -5px;
        bottom: -5px;
        width: 13px;
        height: 13px;
        border-radius: 3px;
        background: #60a5fa;
        box-shadow: 0 0 0 2px rgba(15,23,42,.7);
        cursor: nwse-resize;
        z-index: 8;
    }
    .og-el.is-active .og-resize { display: block; }
    .og-glass { position: absolute; inset: 0; pointer-events: none; z-index: 1; display: none; }
    .og-glass.is-on { display: block; }
    .og-glass-panel {
        position: absolute; left: 3%; right: 3%; top: 5.7%; bottom: 5.7%;
        border-radius: 28px; background: rgba(15,23,42,.28);
    }
    .og-glass-bar {
        position: absolute; left: 3%; top: 5.7%; bottom: 5.7%; width: 1%;
        border-radius: 4px 0 0 4px;
    }
    .og-del {
        display: none;
        position: absolute;
        top: 6px;
        right: 6px;
        width: 24px;
        height: 24px;
        border-radius: 999px;
        border: 0;
        background: rgba(15,23,42,.86);
        color: #fff;
        cursor: pointer;
        align-items: center;
        justify-content: center;
        z-index: 6;
    }
    .og-el.is-active .og-del { display: flex; }
    .og-asset {
        display: flex;
        gap: 10px;
        align-items: center;
        padding: 10px;
        border: 1px solid #374151;
        border-radius: 14px;
        background: #1f2937;
    }
    .og-asset img {
        width: 52px;
        height: 52px;
        border-radius: 10px;
        object-fit: cover;
        background: #111827;
        flex-shrink: 0;
    }
    .og-asset.is-off { opacity: .55; }
    .og-asset.is-off img { filter: grayscale(1); }
    .og-style-card {
        position: relative;
        border-radius: 14px;
        overflow: hidden;
        border: 1px solid #374151;
        cursor: pointer;
        height: 64px;
        transition: transform .15s, border-color .15s, box-shadow .15s;
    }
    .og-style-card:hover { transform: translateY(-2px); border-color: #6b7280; }
    .og-style-card.is-active { border-color: #60a5fa; box-shadow: 0 0 0 3px rgba(59,130,246,.25); }
    .og-style-card span {
        position: absolute; left: 8px; bottom: 6px;
        font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase;
        color: #fff; text-shadow: 0 1px 6px rgba(0,0,0,.6);
    }
    .og-chip {
        padding: 8px 12px; border-radius: 11px; border: 1px solid #374151;
        background: #1f2937; color: #d1d5db; font-size: 12px; font-weight: 600;
        cursor: pointer; transition: .15s;
    }
    .og-chip:hover { border-color: #4b5563; }
    .og-chip.is-active { border-color: #3b82f6; background: rgba(59,130,246,.14); color: #fff; }
    .og-chip:disabled { opacity: .45; cursor: default; }
    .og-preset-card {
        display: flex; flex-direction: column; gap: 6px;
        padding: 8px; border-radius: 14px; border: 1px solid #374151;
        background: #111827; text-align: left; cursor: pointer; transition: .15s;
    }
    .og-preset-card:hover { border-color: #6b7280; transform: translateY(-1px); }
    .og-preset-card.is-active { border-color: #60a5fa; box-shadow: 0 0 0 3px rgba(59,130,246,.22); }
    .og-preset-name { font-size: 12px; font-weight: 700; color: #e5e7eb; line-height: 1.2; }
    .og-preset-hint { font-size: 10px; color: #9ca3af; line-height: 1.25; }
    .og-preset-mini {
        position: relative; width: 100%; aspect-ratio: 1200 / 630;
        border-radius: 8px; overflow: hidden;
        background: linear-gradient(135deg, #0f172a, #1e293b);
    }
    .og-preset-mini i { position: absolute; display: block; border-radius: 3px; }
    .og-mini-photo { background: rgba(147,197,253,.42); border-radius: 6px; }
    .og-mini-logo { background: #fff; border-radius: 4px; }
    .og-mini-brand { background: rgba(255,255,255,.38); }
    .og-mini-title { background: rgba(255,255,255,.88); }
    .og-mini-desc { background: rgba(255,255,255,.28); }
    .og-mini-domain { background: rgba(96,165,250,.55); }
    .og-user-preset {
        display: grid; grid-template-columns: 72px minmax(0,1fr) auto auto;
        gap: 8px; align-items: center; padding: 6px 6px 6px 6px;
        border: 1px solid #374151; border-radius: 12px; background: #1f2937;
    }
    .og-user-preset.is-active { border-color: #3b82f6; }
    .og-user-preset .og-preset-mini { border-radius: 7px; }
    .og-user-empty { font-size: 12px; color: #9ca3af; line-height: 1.4; }
    .og-tg {
        background: #182533;
        border-radius: 16px;
        padding: 10px 10px 12px;
        box-shadow: inset 0 0 0 1px rgba(255,255,255,.04);
    }
    .og-tg-card { background: #212d3b; border-radius: 12px; overflow: hidden; }
    .og-tg-img { width: 100%; aspect-ratio: 1200/630; background-size: cover; background-position: center; }
    .og-input {
        width: 100%; background: #1f2937; border: 1px solid #4b5563; border-radius: 12px;
        color: #fff; padding: 10px 12px; outline: none;
    }
    .og-input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.18); }
    .og-toggle { display: flex; align-items: center; gap: 10px; cursor: pointer; }
    .og-toggle input { accent-color: #3b82f6; width: 16px; height: 16px; }
</style>

<div id="ogEditorModal" class="og-editor-overlay fixed inset-0 bg-black/80 hidden z-50 overflow-y-auto">
    <div class="min-h-full flex items-center justify-center p-3 sm:p-6">
        <div class="og-shell border border-gray-700 rounded-3xl w-full max-w-6xl shadow-2xl relative">
            <button type="button" onclick="RELinkOG.close()" class="absolute top-4 right-4 text-gray-400 hover:text-white transition p-1 z-10">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>

            <div class="px-6 pt-6 pb-4 border-b border-gray-800">
                <div class="flex items-center gap-3 pr-10">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-fuchsia-500/20 to-sky-500/20 text-fuchsia-300 flex items-center justify-center border border-white/5">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-semibold text-white">Превью в Telegram</h3>
                        <p class="text-sm text-gray-400">Стиль карточки и расположение блоков — перетаскивай прямо на макете</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-5 gap-0">
                <div class="xl:col-span-3 p-5 sm:p-6">
                    <div class="flex items-center justify-between mb-3">
                        <div class="text-xs text-gray-400 font-mono" id="ogEditorLink"></div>
                        <div class="text-[11px] text-gray-500" id="ogDragHint">Потяни блок · за угол — размер текста и картинки</div>
                    </div>
                    <div class="og-stage-wrap">
                        <div id="ogStage" class="og-stage">
                            <div class="og-stage-grid"></div>
                            <div id="ogGlass" class="og-glass">
                                <div class="og-glass-panel"></div>
                                <div class="og-glass-bar" id="ogGlassBar"></div>
                            </div>
                            <div class="og-el og-el-media" data-el="photo">
                                <img alt="og:image" id="ogPhotoImg">
                                <button type="button" class="og-del" data-remove="photo" title="Убрать фото">×</button>
                                <span class="og-resize" data-resize="photo"></span>
                            </div>
                            <div class="og-el og-el-media" data-el="logo">
                                <img alt="og:logo" id="ogLogoImg">
                                <button type="button" class="og-del" data-remove="logo" title="Убрать логотип">×</button>
                                <span class="og-resize" data-resize="logo"></span>
                            </div>
                            <div class="og-el" data-el="brand"><?php echo htmlspecialchars($brand); ?><span class="og-resize" data-resize="brand"></span></div>
                            <div class="og-el" data-el="title">Заголовок ссылки<span class="og-resize" data-resize="title"></span></div>
                            <div class="og-el" data-el="desc">Короткое описание для превью<span class="og-resize" data-resize="desc"></span></div>
                            <div class="og-el" data-el="domain"><?php echo htmlspecialchars($domain); ?><span class="og-resize" data-resize="domain"></span></div>
                        </div>
                    </div>

                    <div class="og-tg mt-5 max-w-sm">
                        <div class="text-[11px] text-sky-300 mb-2 px-1">Telegram</div>
                        <div class="og-tg-card">
                            <div id="ogTgImg" class="og-tg-img"></div>
                            <div class="px-3 py-2">
                                <div id="ogTgTitle" class="text-sm text-white font-medium leading-snug"></div>
                                <div id="ogTgDesc" class="text-xs text-gray-400 mt-1 line-clamp-2"></div>
                                <div class="text-[11px] text-gray-500 mt-1"><?php echo htmlspecialchars($domain); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="xl:col-span-2 p-5 sm:p-6 border-t xl:border-t-0 xl:border-l border-gray-800 space-y-5 max-h-[78vh] overflow-y-auto">
                    <section>
                        <h4 class="text-sm font-semibold text-white mb-3">Стиль</h4>
                        <div id="ogStyles" class="grid grid-cols-2 gap-2">
                            <?php foreach ($styles as $style): ?>
                                <button type="button" class="og-style-card" data-style="<?php echo htmlspecialchars($style['id']); ?>"
                                    style="background: linear-gradient(135deg, <?php echo htmlspecialchars($style['bg1']); ?>, <?php echo htmlspecialchars($style['bg2']); ?>);">
                                    <span><?php echo htmlspecialchars($style['name']); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section>
                        <h4 class="text-sm font-semibold text-white mb-3">Композиция</h4>
                        <div id="ogPresets" class="grid grid-cols-2 gap-2">
                            <?php foreach ($presets as $presetKey => $presetLayout):
                                $meta = $presetMeta[$presetKey] ?? ['name' => $presetKey, 'hint' => ''];
                            ?>
                                <button type="button" class="og-preset-card" data-preset="<?php echo htmlspecialchars($presetKey); ?>">
                                    <?php echo function_exists('ogPresetThumbHtml') ? ogPresetThumbHtml($presetLayout) : ''; ?>
                                    <span class="og-preset-name"><?php echo htmlspecialchars($meta['name']); ?></span>
                                    <span class="og-preset-hint"><?php echo htmlspecialchars($meta['hint']); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section>
                        <h4 class="text-sm font-semibold text-white mb-3">Мои пресеты</h4>
                        <div class="flex gap-2 mb-2">
                            <input id="ogPresetName" class="og-input text-sm flex-1" maxlength="40" placeholder="Имя, например Teams-карточка">
                            <button type="button" class="og-chip whitespace-nowrap" onclick="RELinkOG.savePreset()">Сохранить</button>
                        </div>
                        <div id="ogUserPresets" class="space-y-2">
                            <p class="og-user-empty">Расставь блоки как нравится и сохрани — пресет появится здесь и на других ссылках.</p>
                        </div>
                    </section>

                    <section>
                        <h4 class="text-sm font-semibold text-white mb-3">С оригинала</h4>
                        <div class="space-y-2">
                            <div class="og-asset" id="ogAssetPhoto">
                                <img id="ogAssetPhotoImg" alt="">
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm text-white font-medium">og:image</div>
                                    <div class="text-[11px] text-gray-400 truncate" id="ogAssetPhotoMeta">Нет картинки</div>
                                </div>
                                <button type="button" class="og-chip" id="ogAssetPhotoBtn" onclick="RELinkOG.toggleAsset('photo')">Убрать</button>
                            </div>
                            <button type="button" class="og-chip w-full" id="ogPhotoFitBtn" onclick="RELinkOG.toggleFit()">Вписать целиком</button>
                            <div class="og-asset" id="ogAssetLogo">
                                <img id="ogAssetLogoImg" alt="">
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm text-white font-medium">og:logo</div>
                                    <div class="text-[11px] text-gray-400 truncate" id="ogAssetLogoMeta">Нет логотипа</div>
                                </div>
                                <button type="button" class="og-chip" id="ogAssetLogoBtn" onclick="RELinkOG.toggleAsset('logo')">Убрать</button>
                            </div>
                        </div>
                    </section>

                    <section class="space-y-3">
                        <label class="block">
                            <span class="text-xs text-gray-400 mb-1 block">Заголовок</span>
                            <input id="ogTitle" class="og-input text-sm" maxlength="110" placeholder="Как ссылка выглядит в Telegram">
                        </label>
                        <label class="block">
                            <span class="text-xs text-gray-400 mb-1 block">Описание</span>
                            <textarea id="ogDesc" rows="3" class="og-input text-sm resize-none" maxlength="240" placeholder="Пара строк под заголовком"></textarea>
                        </label>
                        <label class="og-toggle text-sm text-gray-300">
                            <input type="checkbox" id="ogUsePhoto">
                            Растянуть фото на весь фон
                        </label>
                    </section>

                    <div class="flex flex-wrap gap-2 pt-1">
                        <button type="button" onclick="RELinkOG.refetch()" class="og-chip">С оригинала</button>
                        <button type="button" onclick="RELinkOG.resetLayout()" class="og-chip">Сбросить макет</button>
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button type="button" onclick="RELinkOG.save()" id="ogSaveBtn" class="flex-1 bg-blue-600 hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl transition font-medium text-sm">
                            Сохранить превью
                        </button>
                        <button type="button" onclick="RELinkOG.close()" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2.5 rounded-xl transition text-sm">Закрыть</button>
                    </div>
                    <p id="ogSaveStatus" class="text-xs text-gray-500 min-h-[1rem]"></p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.RELinkOG = (function () {
    const STYLES = <?php echo json_encode(array_values($styles), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const PRESETS = <?php echo json_encode($presets, JSON_UNESCAPED_UNICODE); ?>;
    const PRESET_META = <?php echo json_encode($presetMeta, JSON_UNESCAPED_UNICODE); ?>;
    const BRAND = <?php echo json_encode($brand, JSON_UNESCAPED_UNICODE); ?>;
    const DOMAIN = <?php echo json_encode($domain, JSON_UNESCAPED_UNICODE); ?>;

    const state = {
        code: '',
        style: 'midnight',
        layout: JSON.parse(JSON.stringify(PRESETS.left)),
        title: '',
        description: '',
        image: '',
        logo: '',
        usePhoto: false,
        originalUrl: '',
        presetKey: 'left',
        userPresetId: 0,
        userPresets: []
    };

    function $(id) { return document.getElementById(id); }
    function endpoint() { return window.location.pathname || 'index.php'; }
    function styleById(id) { return STYLES.find(function (s) { return s.id === id; }) || STYLES[0]; }
    function assetSrc(kind) {
        if (!state.code) return '';
        const url = kind === 'logo' ? state.logo : state.image;
        if (!url) return '';
        const asset = kind === 'logo' ? 'logo' : 'image';
        return 'og.php?c=' + encodeURIComponent(state.code) + '&asset=' + asset;
    }
    function layerOn(key) {
        return !!(state.layout[key] && state.layout[key].on && (key === 'logo' ? state.logo : state.image));
    }
    function keepMediaFlags(next) {
        ['photo', 'logo'].forEach(function (key) {
            if (state.layout[key] && typeof state.layout[key].on !== 'undefined' && next[key]) {
                next[key].on = state.layout[key].on;
            }
        });
        next.v = 3;
        return next;
    }

    function markLayoutDirty() {
        state.presetKey = '';
        state.userPresetId = 0;
    }

    function stageScale() {
        const stage = $('ogStage');
        return stage.getBoundingClientRect().width / 1200;
    }

    function applyStage() {
        const stage = $('ogStage');
        const st = styleById(state.style);
        const scale = stageScale();
        const bgPhoto = state.usePhoto && state.image;
        const bgUrl = bgPhoto ? assetSrc('photo') : '';
        stage.style.background = bgPhoto
            ? ('linear-gradient(180deg, rgba(2,6,23,.35), rgba(2,6,23,' + (st.vignette || 0.25) + ')), url(' + JSON.stringify(bgUrl) + ') center/cover')
            : ('linear-gradient(135deg, ' + st.bg1 + ', ' + st.bg2 + ')');

        $('ogGlass').classList.toggle('is-on', !!st.glass);
        $('ogGlassBar').style.background = st.accent || '#60a5fa';

        const brand = stage.querySelector('[data-el="brand"]');
        const title = stage.querySelector('[data-el="title"]');
        const desc = stage.querySelector('[data-el="desc"]');
        const domain = stage.querySelector('[data-el="domain"]');
        brand.childNodes[0].nodeValue = BRAND;
        title.childNodes[0].nodeValue = state.title || 'Заголовок ссылки';
        desc.childNodes[0].nodeValue = state.description || 'Короткое описание для превью';
        desc.style.display = state.description ? '' : 'none';
        domain.childNodes[0].nodeValue = DOMAIN;
        brand.style.color = st.brand;
        title.style.color = st.title;
        desc.style.color = st.muted;
        domain.style.color = st.domain;

        ['brand', 'title', 'desc', 'domain'].forEach(function (key) {
            const el = stage.querySelector('[data-el="' + key + '"]');
            const pos = state.layout[key] || PRESETS.left[key];
            el.style.left = pos.x + '%';
            el.style.top = pos.y + '%';
            el.style.width = (pos.w || 42) + '%';
            el.style.height = '';
            el.style.fontSize = ((pos.fs || 20) * scale) + 'px';
        });

        const photoFit = (state.layout.photo && state.layout.photo.fit) || 'contain';
        ['photo', 'logo'].forEach(function (key) {
            const el = stage.querySelector('[data-el="' + key + '"]');
            const pos = state.layout[key] || PRESETS.left[key];
            const on = layerOn(key);
            el.style.display = on ? 'block' : 'none';
            el.style.left = pos.x + '%';
            el.style.top = pos.y + '%';
            el.style.width = (pos.w || 30) + '%';
            el.style.height = (pos.h || 30) + '%';
            if (key === 'photo') el.classList.toggle('is-cover', photoFit === 'cover');
            const img = el.querySelector('img');
            const src = assetSrc(key);
            if (on && src && img.getAttribute('src') !== src) img.src = src;
        });

        const photoOn = layerOn('photo');
        const logoOn = layerOn('logo');
        $('ogAssetPhoto').classList.toggle('is-off', !photoOn);
        $('ogAssetLogo').classList.toggle('is-off', !logoOn);
        $('ogAssetPhotoImg').src = state.image ? assetSrc('photo') : '';
        $('ogAssetLogoImg').src = state.logo ? assetSrc('logo') : '';
        $('ogAssetPhotoMeta').textContent = state.image ? (photoOn ? 'На карточке' : 'Убрано с карточки') : 'На странице нет og:image';
        $('ogAssetLogoMeta').textContent = state.logo ? (logoOn ? 'На карточке' : 'Убрано с карточки') : 'На странице нет og:logo';
        $('ogAssetPhotoBtn').textContent = photoOn ? 'Убрать' : 'Вернуть';
        $('ogAssetLogoBtn').textContent = logoOn ? 'Убрать' : 'Вернуть';
        $('ogAssetPhotoBtn').disabled = !state.image;
        $('ogAssetLogoBtn').disabled = !state.logo;
        $('ogPhotoFitBtn').textContent = photoFit === 'cover' ? 'Сейчас обрезает · вписать' : 'Вписано целиком';
        $('ogPhotoFitBtn').disabled = !state.image;

        document.querySelectorAll('.og-style-card').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-style') === state.style);
        });
        document.querySelectorAll('#ogPresets .og-preset-card').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-preset') === state.presetKey);
        });
        document.querySelectorAll('#ogUserPresets .og-user-preset').forEach(function (row) {
            row.classList.toggle('is-active', String(row.getAttribute('data-id')) === String(state.userPresetId || ''));
        });

        $('ogTgTitle').textContent = state.title || 'Заголовок ссылки';
        $('ogTgDesc').textContent = state.description || 'Превью короткой ссылки';
        $('ogTgImg').style.background = stage.style.background;
    }

    function bindDrag() {
        const stage = $('ogStage');
        stage.querySelectorAll('.og-el').forEach(function (el) {
            el.addEventListener('pointerdown', function (e) {
                if (e.button !== 0) return;
                if (e.target.closest && (e.target.closest('.og-del') || e.target.closest('.og-resize'))) return;
                e.preventDefault();
                stage.querySelectorAll('.og-el').forEach(function (n) { n.classList.remove('is-active'); });
                el.classList.add('is-active');
                stage.classList.add('is-dragging');
                const box = stage.getBoundingClientRect();
                const start = el.getBoundingClientRect();
                const ox = e.clientX - start.left;
                const oy = e.clientY - start.top;
                const key = el.dataset.el;
                function move(ev) {
                    let x = ((ev.clientX - ox - box.left) / box.width) * 100;
                    let y = ((ev.clientY - oy - box.top) / box.height) * 100;
                    const maxX = (key === 'photo' || key === 'logo') ? 88 : 78;
                    x = Math.max(1, Math.min(maxX, x));
                    y = Math.max(1, Math.min(86, y));
                    const prev = state.layout[key] || {};
                    state.layout[key] = Object.assign({}, prev, {
                        x: Math.round(x * 10) / 10,
                        y: Math.round(y * 10) / 10
                    });
                    markLayoutDirty();
                    applyStage();
                }
                function up() {
                    stage.classList.remove('is-dragging');
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                }
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
            });
        });
        stage.querySelectorAll('.og-del').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleAsset(btn.getAttribute('data-remove'));
            });
        });
    }

    function bindResize() {
        const stage = $('ogStage');
        stage.querySelectorAll('.og-resize').forEach(function (handle) {
            handle.addEventListener('pointerdown', function (e) {
                if (e.button !== 0) return;
                e.preventDefault();
                e.stopPropagation();
                const key = handle.getAttribute('data-resize');
                const el = stage.querySelector('[data-el="' + key + '"]');
                stage.querySelectorAll('.og-el').forEach(function (n) { n.classList.remove('is-active'); });
                el.classList.add('is-active');
                stage.classList.add('is-dragging');
                const box = stage.getBoundingClientRect();
                const start = el.getBoundingClientRect();
                const prev = Object.assign({}, state.layout[key] || {});
                const startH = Math.max(8, start.height);
                const startFs = prev.fs || 20;
                function move(ev) {
                    const wpx = Math.max(24, ev.clientX - start.left);
                    const hpx = Math.max(18, ev.clientY - start.top);
                    const wPct = Math.max(4, Math.min(92, (wpx / box.width) * 100));
                    const hPct = Math.max(4, Math.min(92, (hpx / box.height) * 100));
                    if (key === 'photo' || key === 'logo') {
                        state.layout[key] = Object.assign({}, prev, {
                            w: Math.round(wPct * 10) / 10,
                            h: Math.round(hPct * 10) / 10
                        });
                    } else {
                        state.layout[key] = Object.assign({}, prev, {
                            w: Math.round(wPct * 10) / 10,
                            fs: Math.round(Math.max(11, Math.min(72, startFs * (hpx / startH))) * 10) / 10
                        });
                    }
                    markLayoutDirty();
                    applyStage();
                }
                function up() {
                    stage.classList.remove('is-dragging');
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                }
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
            });
        });
    }

    function setStatus(text, ok) {
        const el = $('ogSaveStatus');
        el.textContent = text || '';
        el.className = 'text-xs min-h-[1rem] ' + (ok === false ? 'text-red-400' : (ok ? 'text-emerald-400' : 'text-gray-500'));
    }

    async function request(action, extra) {
        const body = new FormData();
        body.append('action', action);
        body.append('code', state.code);
        if (extra) {
            Object.keys(extra).forEach(function (k) { body.append(k, extra[k]); });
        }
        const res = await fetch(endpoint(), { method: 'POST', body: body, credentials: 'same-origin' });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Ошибка');
        return data;
    }

    function applyPayload(data) {
        const link = data.link || {};
        state.code = link.code || state.code;
        state.title = link.title || '';
        state.description = link.description || '';
        state.image = link.image || '';
        state.logo = link.logo || '';
        state.style = link.style || 'midnight';
        state.layout = link.layout || JSON.parse(JSON.stringify(PRESETS.left));
        state.usePhoto = !!link.use_photo;
        state.originalUrl = link.original_url || '';
        $('ogTitle').value = state.title;
        $('ogDesc').value = state.description;
        $('ogUsePhoto').checked = state.usePhoto;
        $('ogEditorLink').textContent = link.url || '';
        if (data.user_presets) renderUserPresets(data.user_presets);
        applyStage();
    }

    function escHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function miniHtml(layout) {
        if (!layout) return '';
        let html = '<div class="og-preset-mini">';
        if (layout.photo) {
            html += '<i class="og-mini-photo" style="left:' + layout.photo.x + '%;top:' + layout.photo.y + '%;width:' + layout.photo.w + '%;height:' + layout.photo.h + '%"></i>';
        }
        if (layout.logo) {
            html += '<i class="og-mini-logo" style="left:' + layout.logo.x + '%;top:' + layout.logo.y + '%;width:' + Math.max(5, layout.logo.w) + '%;height:' + Math.max(8, layout.logo.h) + '%"></i>';
        }
        const bars = { brand: 6, title: 13, desc: 7, domain: 5 };
        Object.keys(bars).forEach(function (key) {
            const p = layout[key];
            if (!p) return;
            html += '<i class="og-mini-' + key + '" style="left:' + p.x + '%;top:' + p.y + '%;width:' + Math.max(10, p.w) + '%;height:' + bars[key] + '%"></i>';
        });
        return html + '</div>';
    }

    function renderUserPresets(list) {
        state.userPresets = list || [];
        const box = $('ogUserPresets');
        if (!state.userPresets.length) {
            box.innerHTML = '<p class="og-user-empty">Расставь блоки как нравится и сохрани — пресет появится здесь и на других ссылках.</p>';
            return;
        }
        box.innerHTML = state.userPresets.map(function (item) {
            const st = styleById(item.style);
            return '<div class="og-user-preset" data-id="' + item.id + '">' +
                miniHtml(item.layout) +
                '<div class="min-w-0">' +
                    '<div class="text-sm text-white font-medium truncate">' + escHtml(item.name) + '</div>' +
                    '<div class="text-[11px] text-gray-400 truncate">' + escHtml(st.name) + (item.use_photo ? ' · фон' : '') + '</div>' +
                '</div>' +
                '<button type="button" class="og-chip" data-apply-preset="' + item.id + '">Взять</button>' +
                '<button type="button" class="og-chip" data-del-preset="' + item.id + '" title="Удалить">×</button>' +
            '</div>';
        }).join('');
    }

    function applyBuiltInPreset(key) {
        const next = JSON.parse(JSON.stringify(PRESETS[key] || PRESETS.left));
        state.layout = keepMediaFlags(next);
        if (state.layout.photo) delete state.layout.photo.srcFit;
        state.presetKey = PRESETS[key] ? key : 'left';
        state.userPresetId = 0;
        applyStage();
        refitPhotoBox();
    }

    function applyUserPreset(id) {
        const item = state.userPresets.find(function (p) { return String(p.id) === String(id); });
        if (!item) return;
        state.style = item.style || state.style;
        state.usePhoto = !!item.use_photo;
        $('ogUsePhoto').checked = state.usePhoto;
        const next = JSON.parse(JSON.stringify(item.layout || PRESETS.left));
        state.layout = keepMediaFlags(next);
        if (state.layout.photo) delete state.layout.photo.srcFit;
        state.userPresetId = item.id;
        state.presetKey = '';
        applyStage();
        refitPhotoBox();
    }

    function refitPhotoBox() {
        const img = $('ogPhotoImg');
        if (!img || !img.complete || !img.naturalWidth) return;
        if (!state.layout.photo || (state.layout.photo.fit || 'contain') !== 'contain') return;
        if (!layerOn('photo')) return;
        const ar = img.naturalWidth / img.naturalHeight;
        const maxW = ((state.layout.photo.w || 42) / 100) * 1200;
        const maxH = ((state.layout.photo.h || 80) / 100) * 630;
        let wpx = maxW;
        let hpx = wpx / ar;
        if (hpx > maxH) {
            hpx = maxH;
            wpx = hpx * ar;
        }
        state.layout.photo.w = Math.round(wpx / 1200 * 1000) / 10;
        state.layout.photo.h = Math.round(hpx / 630 * 1000) / 10;
        state.layout.photo.srcFit = img.src;
        applyStage();
    }

    async function savePreset() {
        let name = ($('ogPresetName').value || '').trim();
        if (!name) {
            const st = styleById(state.style);
            const meta = PRESET_META[state.presetKey] || {};
            name = (meta.name ? (st.name + ' · ' + meta.name) : (st.name + ' · мой'));
        }
        setStatus('Сохраняю пресет…');
        try {
            const data = await request('save_og_preset', {
                name: name,
                style: state.style,
                layout: JSON.stringify(state.layout),
                use_photo: state.usePhoto ? '1' : '0'
            });
            $('ogPresetName').value = '';
            renderUserPresets(data.user_presets || []);
            const saved = (data.user_presets || []).find(function (p) { return p.name === name; });
            if (saved) state.userPresetId = saved.id;
            applyStage();
            setStatus('Пресет «' + name + '» сохранён — его можно брать на любой ссылке', true);
        } catch (e) {
            setStatus(e.message, false);
        }
    }

    async function deletePreset(id) {
        setStatus('Удаляю пресет…');
        try {
            const data = await request('delete_og_preset', { preset_id: String(id) });
            if (String(state.userPresetId) === String(id)) state.userPresetId = 0;
            renderUserPresets(data.user_presets || []);
            applyStage();
            setStatus('Пресет удалён');
        } catch (e) {
            setStatus(e.message, false);
        }
    }

    async function open(code) {
        state.code = code;
        $('ogEditorModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setStatus('Загружаю мета…');
        try {
            const data = await request('get_og_meta');
            applyPayload(data);
            setStatus('Потяни блок или угол размера, затем сохрани');
        } catch (e) {
            setStatus(e.message, false);
        }
    }

    function close() {
        $('ogEditorModal').classList.add('hidden');
        document.body.style.overflow = '';
    }

    async function save() {
        setStatus('Сохраняю…');
        $('ogSaveBtn').disabled = true;
        try {
            const data = await request('save_og_meta', {
                title: state.title,
                description: state.description,
                style: state.style,
                layout: JSON.stringify(state.layout),
                use_photo: state.usePhoto ? '1' : '0'
            });
            applyPayload(data);
            setStatus('Превью сохранено. В Telegram обнови карточку через @webpagebot', true);
        } catch (e) {
            setStatus(e.message, false);
        }
        $('ogSaveBtn').disabled = false;
    }

    async function refetch() {
        setStatus('Тяну мета с оригинала…');
        try {
            const data = await request('refetch_og_meta');
            applyPayload(data);
            if (state.image) {
                if (!state.layout.photo) state.layout.photo = JSON.parse(JSON.stringify(PRESETS.left.photo));
                state.layout.photo.on = 1;
                delete state.layout.photo.srcFit;
            }
            if (state.logo) {
                if (!state.layout.logo) state.layout.logo = JSON.parse(JSON.stringify(PRESETS.left.logo));
                state.layout.logo.on = 1;
            }
            applyStage();
            refitPhotoBox();
            setStatus('Взял заголовок, описание, фото и логотип со страницы', true);
        } catch (e) {
            setStatus(e.message, false);
        }
    }

    function resetLayout() {
        const st = styleById(state.style);
        applyBuiltInPreset(st.layout || 'left');
    }

    function toggleAsset(key) {
        if (key !== 'photo' && key !== 'logo') return;
        if (key === 'photo' && !state.image) return;
        if (key === 'logo' && !state.logo) return;
        if (!state.layout[key]) state.layout[key] = JSON.parse(JSON.stringify(PRESETS.left[key]));
        state.layout[key].on = state.layout[key].on ? 0 : 1;
        applyStage();
    }

    function toggleFit() {
        if (!state.layout.photo) state.layout.photo = JSON.parse(JSON.stringify(PRESETS.left.photo));
        state.layout.photo.fit = (state.layout.photo.fit === 'cover') ? 'contain' : 'cover';
        delete state.layout.photo.srcFit;
        applyStage();
        refitPhotoBox();
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindDrag();
        bindResize();
        window.addEventListener('resize', function () {
            if (!$('ogEditorModal').classList.contains('hidden')) applyStage();
        });
        $('ogPhotoImg').addEventListener('load', function () {
            if (state.layout.photo && state.layout.photo.srcFit === this.src) return;
            refitPhotoBox();
        });
        document.querySelectorAll('.og-style-card').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.style = btn.getAttribute('data-style');
                const st = styleById(state.style);
                applyBuiltInPreset(st.layout || 'left');
            });
        });
        document.querySelectorAll('#ogPresets .og-preset-card').forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyBuiltInPreset(btn.getAttribute('data-preset'));
            });
        });
        $('ogUserPresets').addEventListener('click', function (e) {
            const applyBtn = e.target.closest('[data-apply-preset]');
            const delBtn = e.target.closest('[data-del-preset]');
            if (delBtn) {
                e.preventDefault();
                deletePreset(delBtn.getAttribute('data-del-preset'));
                return;
            }
            const row = e.target.closest('.og-user-preset');
            if (applyBtn || row) {
                e.preventDefault();
                applyUserPreset((applyBtn && applyBtn.getAttribute('data-apply-preset')) || row.getAttribute('data-id'));
            }
        });
        $('ogPresetName').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                savePreset();
            }
        });
        $('ogTitle').addEventListener('input', function () {
            state.title = this.value;
            applyStage();
        });
        $('ogDesc').addEventListener('input', function () {
            state.description = this.value;
            applyStage();
        });
        $('ogUsePhoto').addEventListener('change', function () {
            state.usePhoto = this.checked;
            applyStage();
        });
        $('ogEditorModal').addEventListener('click', function (e) {
            if (e.target.id === 'ogEditorModal') close();
        });
        document.addEventListener('keydown', function (e) {
            if ($('ogEditorModal').classList.contains('hidden')) return;
            if (e.key === 'Escape') close();
            if ((e.key === 'Backspace' || e.key === 'Delete') && document.activeElement && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                const active = document.querySelector('#ogStage .og-el.is-active');
                if (active && (active.dataset.el === 'photo' || active.dataset.el === 'logo')) {
                    e.preventDefault();
                    toggleAsset(active.dataset.el);
                }
            }
        });
    });

    return { open: open, close: close, save: save, refetch: refetch, resetLayout: resetLayout, toggleAsset: toggleAsset, toggleFit: toggleFit, savePreset: savePreset };
})();

function showOgEditor(shortCode) { RELinkOG.open(shortCode); }
</script>
        <?php
    }
}
relink_og_editor_markup();
