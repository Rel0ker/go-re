<?php
/**
 * Редактор QR-кода: все параметры goQR.me API + живое превью
 */
if (!function_exists('relink_qr_editor_markup')) {
    function relink_qr_editor_markup() {
        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;
        ?>
<style>
    .qr-editor-overlay { backdrop-filter: blur(10px); }
    .qr-swatch { width: 36px; height: 36px; border-radius: 10px; border: 2px solid transparent; cursor: pointer; transition: transform .15s, border-color .15s, box-shadow .15s; position: relative; }
    .qr-swatch:hover { transform: translateY(-2px); }
    .qr-swatch.is-active { border-color: #60a5fa; box-shadow: 0 0 0 3px rgba(96,165,250,.25); }
    .qr-mini { width: 100%; height: 100%; display: grid; grid-template-columns: repeat(4, 1fr); grid-template-rows: repeat(4, 1fr); gap: 1px; padding: 5px; border-radius: 8px; overflow: hidden; }
    .qr-mini i { display: block; border-radius: 1px; }
    .qr-chip { display: flex; flex-direction: column; align-items: center; gap: 6px; min-width: 68px; padding: 10px 8px; border-radius: 12px; border: 1px solid #374151; background: #1f2937; color: #d1d5db; cursor: pointer; transition: all .15s; }
    .qr-chip:hover { border-color: #4b5563; background: #273244; }
    .qr-chip.is-active { border-color: #3b82f6; background: rgba(59,130,246,.12); color: #fff; }
    .qr-chip svg { width: 22px; height: 22px; }
    .qr-chip span { font-size: 10px; letter-spacing: .02em; text-transform: uppercase; font-weight: 600; }
    .qr-range { accent-color: #3b82f6; }
    .qr-preview-frame { background: repeating-conic-gradient(#e5e7eb 0% 25%, #fff 0% 50%) 50% / 16px 16px; }
    .qr-style-btn { width: 40px; height: 40px; border-radius: 10px; background: #fff; border: 2px solid transparent; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; padding: 0; transition: transform .15s, border-color .15s, box-shadow .15s; }
    .qr-style-btn:hover { transform: translateY(-1px); }
    .qr-style-btn.is-active { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.25); }
    .qr-style-btn svg { width: 24px; height: 24px; color: #111827; display: block; }
</style>

<div id="qrEditorModal" class="qr-editor-overlay fixed inset-0 bg-black/75 hidden z-50 overflow-y-auto">
    <div class="min-h-full flex items-center justify-center p-4">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl w-full max-w-5xl shadow-2xl relative">
            <button type="button" onclick="RELinkQR.close()" class="absolute top-4 right-4 text-gray-400 hover:text-white transition p-1">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>

            <div class="px-6 pt-6 pb-4 border-b border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-500/15 text-blue-400 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-semibold text-white">Редактор QR-кода</h3>
                        <p class="text-sm text-gray-400">Узоры модулей, рамка и центр маркеров, цвета, ECC и формат</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-5 gap-0">
                <div class="lg:col-span-2 p-6 border-b lg:border-b-0 lg:border-r border-gray-700">
                    <div class="text-xs text-gray-400 mb-2">Короткая ссылка</div>
                    <div class="flex items-center gap-2 mb-5">
                        <div id="qrEditorLink" class="text-blue-400 font-mono text-sm break-all"></div>
                        <button type="button" onclick="RELinkQR.copy()" class="text-gray-400 hover:text-white" title="Копировать">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                        </button>
                    </div>

                    <div class="qr-preview-frame rounded-2xl p-5 flex items-center justify-center min-h-[280px]">
                        <canvas id="qrEditorCanvas" class="max-w-full rounded-lg shadow-lg" style="max-height: 320px;"></canvas>
                        <img id="qrEditorImage" alt="QR-код" class="hidden max-w-full rounded-lg shadow-lg" style="max-height: 320px;">
                    </div>
                    <p class="text-center text-xs text-gray-500 mt-3" id="qrEditorHint">Превью обновляется при изменении настроек</p>

                    <div class="flex gap-3 mt-5">
                        <button type="button" onclick="RELinkQR.download()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-xl transition font-medium text-sm inline-flex items-center justify-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                            Скачать
                        </button>
                        <button type="button" onclick="RELinkQR.reset()" class="bg-gray-700 hover:bg-gray-600 text-white px-4 py-2.5 rounded-xl transition text-sm">Сброс</button>
                    </div>
                </div>

                <div class="lg:col-span-3 p-6 space-y-6 max-h-[70vh] overflow-y-auto">
                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Стиль</h4>
                        </div>
                        <div id="qrPresets" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-fuchsia-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h4v4H4V6zm6 0h4v4h-4V6zm6 0h4v4h-4V6zM4 12h4v4H4v-4zm6 6h4v4h-4v-4z"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Узор модулей</h4>
                        </div>
                        <div id="qrDotStyles" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-orange-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5h6v6H5V5zm8 0h6v6h-6V5zM5 13h6v6H5v-6z"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Рамка маркера</h4>
                        </div>
                        <div id="qrEyeStyles" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-pink-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8a4 4 0 100 8 4 4 0 000-8z"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Центр маркера</h4>
                        </div>
                        <div id="qrPupilStyles" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm12-8a4 4 0 100-8 4 4 0 000 8z"></path></svg>
                                <h4 class="text-sm font-semibold text-white">Цвет модулей</h4>
                            </div>
                            <label class="flex items-center gap-2 text-xs text-gray-400">
                                Свой
                                <input type="color" id="qrColorPicker" value="#111111" class="w-8 h-8 rounded border-0 bg-transparent cursor-pointer">
                            </label>
                        </div>
                        <div id="qrColors" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V5z"></path></svg>
                                <h4 class="text-sm font-semibold text-white">Фон</h4>
                            </div>
                            <label class="flex items-center gap-2 text-xs text-gray-400">
                                Свой
                                <input type="color" id="qrBgPicker" value="#ffffff" class="w-8 h-8 rounded border-0 bg-transparent cursor-pointer">
                            </label>
                        </div>
                        <div id="qrBgs" class="flex flex-wrap gap-2"></div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Коррекция ошибок</h4>
                        </div>
                        <div class="flex flex-wrap gap-2" id="qrEcc"></div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Формат файла</h4>
                        </div>
                        <div class="flex flex-wrap gap-2" id="qrFormats"></div>
                    </section>

                    <section class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path></svg>
                                    <h4 class="text-sm font-semibold text-white">Размер</h4>
                                </div>
                                <span id="qrSizeLabel" class="text-xs text-gray-400">280×280</span>
                            </div>
                            <input type="range" id="qrSize" min="80" max="1000" step="10" value="280" class="qr-range w-full">
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-lime-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16M8 4v16M16 4v16"></path></svg>
                                    <h4 class="text-sm font-semibold text-white">Отступ</h4>
                                </div>
                                <span id="qrMarginLabel" class="text-xs text-gray-400">1</span>
                            </div>
                            <input type="range" id="qrMargin" min="0" max="50" step="1" value="1" class="qr-range w-full">
                        </div>
                    </section>

                    <section>
                        <div class="flex items-center gap-2 mb-3">
                            <svg class="w-4 h-4 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5h12M9 3v2m-6 8h16M5 13v6m14-14v14"></path></svg>
                            <h4 class="text-sm font-semibold text-white">Кодировка</h4>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="text-xs text-gray-400">Источник
                                <select id="qrCharsetSource" class="mt-1 w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm">
                                    <option value="UTF-8">UTF-8</option>
                                    <option value="ISO-8859-1">ISO-8859-1</option>
                                </select>
                            </label>
                            <label class="text-xs text-gray-400">Цель
                                <select id="qrCharsetTarget" class="mt-1 w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm">
                                    <option value="UTF-8">UTF-8</option>
                                    <option value="ISO-8859-1">ISO-8859-1</option>
                                </select>
                            </label>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="qrcode.min.js"></script>
<script>
window.RELinkQR = (function () {
    const defaults = {
        color: '#111111',
        bgcolor: '#ffffff',
        ecc: 'M',
        format: 'svg',
        size: 280,
        margin: 1,
        charsetSource: 'UTF-8',
        charsetTarget: 'UTF-8',
        dot: 'square',
        eye: 'square',
        pupil: 'square'
    };

    const presets = [
        { id: 'classic', name: 'Классика', color: '#111111', bgcolor: '#ffffff' },
        { id: 'invert', name: 'Инверсия', color: '#ffffff', bgcolor: '#111111' },
        { id: 'ocean', name: 'Океан', color: '#0369a1', bgcolor: '#e0f2fe' },
        { id: 'forest', name: 'Лес', color: '#047857', bgcolor: '#ecfdf5' },
        { id: 'sunset', name: 'Закат', color: '#c2410c', bgcolor: '#fff7ed' },
        { id: 'violet', name: 'Виноград', color: '#6d28d9', bgcolor: '#f5f3ff' },
        { id: 'ruby', name: 'Рубин', color: '#be123c', bgcolor: '#fff1f2' },
        { id: 'night', name: 'Ночь', color: '#38bdf8', bgcolor: '#020617' }
    ];

    const colors = ['#111111', '#0f172a', '#0369a1', '#047857', '#c2410c', '#6d28d9', '#be123c', '#ffffff'];
    const bgs = ['#ffffff', '#f8fafc', '#e0f2fe', '#ecfdf5', '#fff7ed', '#f5f3ff', '#111111', '#020617'];

    const eccLevels = [
        { id: 'L', name: 'L 7%', bars: 1 },
        { id: 'M', name: 'M 15%', bars: 2 },
        { id: 'Q', name: 'Q 25%', bars: 3 },
        { id: 'H', name: 'H 30%', bars: 4 }
    ];

    const formats = [
        { id: 'svg', name: 'SVG' },
        { id: 'png', name: 'PNG' },
        { id: 'gif', name: 'GIF' },
        { id: 'jpg', name: 'JPG' },
        { id: 'eps', name: 'EPS' }
    ];

    const dotStyles = [
        { id: 'square', icon: '<rect x="5" y="5" width="5" height="5"/><rect x="12" y="5" width="5" height="5"/><rect x="5" y="12" width="5" height="5"/><rect x="13" y="13" width="3" height="3"/>' },
        { id: 'rounded', icon: '<rect x="5" y="5" width="5" height="5" rx="1.4"/><rect x="12" y="5" width="5" height="5" rx="1.4"/><rect x="5" y="12" width="5" height="5" rx="1.4"/><rect x="13" y="13" width="3" height="3" rx="1"/>' },
        { id: 'fluid', icon: '<path d="M5 7.5A2.5 2.5 0 017.5 5H14a3 3 0 013 3v6.5A2.5 2.5 0 0114.5 17H8a3 3 0 01-3-3V7.5z"/>' },
        { id: 'dots', icon: '<circle cx="8" cy="8" r="2.6"/><circle cx="16" cy="8" r="2.6"/><circle cx="8" cy="16" r="2.6"/><circle cx="16" cy="16" r="1.7"/>' },
        { id: 'small', icon: '<circle cx="8" cy="8" r="1.6"/><circle cx="16" cy="8" r="1.6"/><circle cx="8" cy="16" r="1.6"/><circle cx="16" cy="16" r="1.1"/>' },
        { id: 'classy', icon: '<path d="M5 5h6v4l-2 2H5V5zm8 0h6v6h-4l-2-2V5zM5 13h6v6H5v-6zm10 2l4 4h-4v-4z"/>' },
        { id: 'classy-round', icon: '<path d="M8 5h7a4 4 0 014 4v3h-5l-3-3H8V5zM5 12h6v7H8a3 3 0 01-3-3v-4z"/>' },
        { id: 'diamond', icon: '<path d="M8 5l3 3-3 3-3-3 3-3zm8 0l3 3-3 3-3-3 3-3zM8 13l3 3-3 3-3-3 3-3z"/>' },
        { id: 'vertical', icon: '<rect x="7" y="5" width="2.2" height="6" rx="1"/><rect x="14.8" y="5" width="2.2" height="6" rx="1"/><rect x="7" y="13" width="2.2" height="6" rx="1"/><rect x="15.2" y="14" width="1.6" height="4" rx=".8"/>' },
        { id: 'horizontal', icon: '<rect x="5" y="7" width="6" height="2.2" rx="1"/><rect x="13" y="7" width="6" height="2.2" rx="1"/><rect x="5" y="14.8" width="6" height="2.2" rx="1"/><rect x="14" y="15.2" width="4" height="1.6" rx=".8"/>' },
        { id: 'plus', icon: '<path d="M10.2 6h3.6v4.2H18v3.6h-4.2V18h-3.6v-4.2H6v-3.6h4.2z"/>' },
        { id: 'star', icon: '<path d="M12 5l1.2 3.6H17l-3 2.3 1.1 3.6L12 12.8 8.9 14.5 10 10.9 7 8.6h3.8z"/>' },
        { id: 'drip', icon: '<path d="M8 6c2 3 3 4 3 6a3 3 0 11-6 0c0-2 1-3 3-6zm8 2c1.4 2 2 3 2 4.4a2 2 0 11-4 0c0-1.4.6-2.4 2-4.4z"/>' },
        { id: 'squircle', icon: '<rect x="5" y="5" width="6" height="6" rx="2.6"/><rect x="13" y="5" width="6" height="6" rx="2.6"/><rect x="5" y="13" width="6" height="6" rx="2.6"/>' }
    ];

    const eyeStyles = [
        { id: 'square', icon: '<rect x="5" y="5" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4"/>' },
        { id: 'rounded', icon: '<rect x="5" y="5" width="14" height="14" rx="3" fill="none" stroke="currentColor" stroke-width="2.4"/>' },
        { id: 'extra', icon: '<rect x="5" y="5" width="14" height="14" rx="6" fill="none" stroke="currentColor" stroke-width="2.4"/>' },
        { id: 'circle', icon: '<circle cx="12" cy="12" r="7" fill="none" stroke="currentColor" stroke-width="2.4"/>' },
        { id: 'leaf', icon: '<path d="M8 5h8a3 3 0 013 3v8a3 3 0 01-3 3H8V5z" fill="none" stroke="currentColor" stroke-width="2.2"/>' },
        { id: 'drop', icon: '<path d="M12 4.5c4 3.2 6.5 5.8 6.5 9.2A6.5 6.5 0 115.5 13.7C5.5 10.3 8 7.7 12 4.5z" fill="none" stroke="currentColor" stroke-width="2"/>' },
        { id: 'thick', icon: '<circle cx="12" cy="12" r="6.2" fill="none" stroke="currentColor" stroke-width="3.6"/>' },
        { id: 'cut', icon: '<path d="M8 5h8l3 3v8l-3 3H8l-3-3V8z" fill="none" stroke="currentColor" stroke-width="2"/>' },
        { id: 'squircle', icon: '<rect x="5" y="5" width="14" height="14" rx="5" fill="none" stroke="currentColor" stroke-width="2.4"/>' },
        { id: 'ring', icon: '<circle cx="12" cy="12" r="7.2" fill="none" stroke="currentColor" stroke-width="1.4"/>' }
    ];

    const pupilStyles = [
        { id: 'square', icon: '<rect x="8" y="8" width="8" height="8"/>' },
        { id: 'rounded', icon: '<rect x="8" y="8" width="8" height="8" rx="2"/>' },
        { id: 'circle', icon: '<circle cx="12" cy="12" r="4"/>' },
        { id: 'diamond', icon: '<path d="M12 6.5l5.5 5.5L12 17.5 6.5 12z"/>' },
        { id: 'star', icon: '<path d="M12 6l1.5 4H18l-3.5 2.6L16 17l-4-2.6L8 17l1.5-4.4L6 10h4.5z"/>' },
        { id: 'plus', icon: '<path d="M10.4 6.5h3.2v3.9H17.5v3.2h-3.9V17.5h-3.2v-3.9H6.5v-3.2h3.9z"/>' },
        { id: 'clover', icon: '<circle cx="12" cy="8.2" r="2.2"/><circle cx="12" cy="15.8" r="2.2"/><circle cx="8.2" cy="12" r="2.2"/><circle cx="15.8" cy="12" r="2.2"/>' },
        { id: 'heart', icon: '<path d="M12 18s-6-3.7-6-8a3.4 3.4 0 016-2.2A3.4 3.4 0 0118 10c0 4.3-6 8-6 8z"/>' },
        { id: 'sparkle', icon: '<path d="M12 5l1.1 5L18 12l-4.9 2L12 19l-1.1-5L6 12l4.9-2z"/>' },
        { id: 'bars', icon: '<rect x="8" y="8.5" width="8" height="1.6"/><rect x="8" y="11.2" width="8" height="1.6"/><rect x="8" y="13.9" width="8" height="1.6"/>' },
        { id: 'octagon', icon: '<path d="M9 7h6l3 3v6l-3 3H9l-3-3V10z"/>' },
        { id: 'dot', icon: '<circle cx="12" cy="12" r="2.4"/>' }
    ];

    let state = Object.assign({}, defaults);
    let shortCode = '';
    let fullUrl = '';
    let timer = null;
    let ready = false;

    function hexToRgb(hex) {
        const h = hex.replace('#', '');
        return [
            parseInt(h.slice(0, 2), 16),
            parseInt(h.slice(2, 4), 16),
            parseInt(h.slice(4, 6), 16)
        ].join('-');
    }

    function styleIcon(svgInner) {
        return `<svg viewBox="0 0 24 24" fill="currentColor">${svgInner}</svg>`;
    }

    function roundedPath(x, y, w, h, tl, tr, br, bl) {
        tl = Math.max(0, tl); tr = Math.max(0, tr); br = Math.max(0, br); bl = Math.max(0, bl);
        return `M${x + tl},${y} H${x + w - tr} Q${x + w},${y} ${x + w},${y + tr} V${y + h - br} Q${x + w},${y + h} ${x + w - br},${y + h} H${x + bl} Q${x},${y + h} ${x},${y + h - bl} V${y + tl} Q${x},${y} ${x + tl},${y} Z`;
    }

    function starPath(cx, cy, r, points, inner) {
        const parts = [];
        const count = points * 2;
        for (let i = 0; i < count; i++) {
            const rad = (Math.PI * i) / points - Math.PI / 2;
            const rr = i % 2 === 0 ? r : r * inner;
            parts.push((i ? 'L' : 'M') + (cx + Math.cos(rad) * rr) + ',' + (cy + Math.sin(rad) * rr));
        }
        return parts.join(' ') + ' Z';
    }

    function heartPath(x, y, s) {
        const cx = x + s / 2;
        const cy = y + s * 0.42;
        return `M${cx},${y + s * 0.88} C${x + s * 0.05},${y + s * 0.58} ${x},${y + s * 0.22} ${cx - s * 0.18},${y + s * 0.12} C${cx},${y - s * 0.08} ${cx},${y + s * 0.28} ${cx},${y + s * 0.28} C${cx},${y + s * 0.28} ${cx},${y - s * 0.08} ${cx + s * 0.18},${y + s * 0.12} C${x + s},${y + s * 0.22} ${x + s * 0.95},${y + s * 0.58} ${cx},${y + s * 0.88} Z`;
    }

    function plusPath(x, y, s) {
        const t = s * 0.32;
        const m = (s - t) / 2;
        return `M${x + m},${y} H${x + m + t} V${y + m} H${x + s} V${y + m + t} H${x + m + t} V${y + s} H${x + m} V${y + m + t} H${x} V${y + m} H${x + m} Z`;
    }

    function diamondPath(x, y, s) {
        const cx = x + s / 2, cy = y + s / 2;
        return `M${cx},${y} L${x + s},${cy} L${cx},${y + s} L${x},${cy} Z`;
    }

    function getBit(modules, x, y) {
        if (x < 0 || y < 0 || x >= modules.size || y >= modules.size) return false;
        return !!modules.get(x, y);
    }

    function finderOrigin(x, y, n) {
        const zones = [[0, 0], [n - 7, 0], [0, n - 7]];
        for (let i = 0; i < zones.length; i++) {
            const fx = zones[i][0], fy = zones[i][1];
            if (x >= fx && x < fx + 7 && y >= fy && y < fy + 7) return [fx, fy];
        }
        return null;
    }

    function modulePath(style, x, y, s, n) {
        const cx = x + s / 2, cy = y + s / 2;
        if (style === 'rounded') return roundedPath(x, y, s, s, s * 0.32, s * 0.32, s * 0.32, s * 0.32);
        if (style === 'fluid') {
            const r = s / 2;
            return roundedPath(x, y, s, s, (n.t || n.l) ? 0 : r, (n.t || n.r) ? 0 : r, (n.b || n.r) ? 0 : r, (n.b || n.l) ? 0 : r);
        }
        if (style === 'dots') return `M${cx},${cy} m-${s * 0.42},0 a${s * 0.42},${s * 0.42} 0 1,0 ${s * 0.84},0 a${s * 0.42},${s * 0.42} 0 1,0 -${s * 0.84},0`;
        if (style === 'small') return `M${cx},${cy} m-${s * 0.28},0 a${s * 0.28},${s * 0.28} 0 1,0 ${s * 0.56},0 a${s * 0.28},${s * 0.28} 0 1,0 -${s * 0.56},0`;
        if (style === 'classy') return `M${x},${y} H${x + s * 0.72} L${x + s},${y + s * 0.28} V${y + s} H${x} Z`;
        if (style === 'classy-round') return roundedPath(x, y, s, s, s * 0.55, 0, s * 0.55, 0);
        if (style === 'diamond') return diamondPath(x + s * 0.08, y + s * 0.08, s * 0.84);
        if (style === 'vertical') return roundedPath(x + s * 0.28, y, s * 0.44, s, s * 0.22, s * 0.22, s * 0.22, s * 0.22);
        if (style === 'horizontal') return roundedPath(x, y + s * 0.28, s, s * 0.44, s * 0.22, s * 0.22, s * 0.22, s * 0.22);
        if (style === 'plus') return plusPath(x + s * 0.08, y + s * 0.08, s * 0.84);
        if (style === 'star') return starPath(cx, cy, s * 0.48, 4, 0.42);
        if (style === 'drip') return `M${cx},${y + s * 0.08} C${x + s * 0.92},${y + s * 0.45} ${x + s * 0.85},${y + s * 0.95} ${cx},${y + s * 0.95} C${x + s * 0.15},${y + s * 0.95} ${x + s * 0.08},${y + s * 0.45} ${cx},${y + s * 0.08} Z`;
        if (style === 'squircle') return roundedPath(x, y, s, s, s * 0.46, s * 0.46, s * 0.46, s * 0.46);
        return `M${x},${y} H${x + s} V${y + s} H${x} Z`;
    }

    function eyeOuterPath(style, x, y, s) {
        if (style === 'rounded') return roundedPath(x, y, s, s, s * 0.18, s * 0.18, s * 0.18, s * 0.18);
        if (style === 'extra' || style === 'squircle') return roundedPath(x, y, s, s, s * 0.36, s * 0.36, s * 0.36, s * 0.36);
        if (style === 'circle' || style === 'thick' || style === 'ring') {
            const cx = x + s / 2, cy = y + s / 2, r = s / 2;
            return `M${cx},${cy} m-${r},0 a${r},${r} 0 1,0 ${r * 2},0 a${r},${r} 0 1,0 -${r * 2},0`;
        }
        if (style === 'leaf') return roundedPath(x, y, s, s, 0, s * 0.34, s * 0.34, 0);
        if (style === 'drop') return `M${x + s / 2},${y} C${x + s},${y + s * 0.28} ${x + s},${y + s * 0.7} ${x + s / 2},${y + s} C${x},${y + s * 0.7} ${x},${y + s * 0.28} ${x + s / 2},${y} Z`;
        if (style === 'cut') return `M${x + s * 0.18},${y} H${x + s * 0.82} L${x + s},${y + s * 0.18} V${y + s * 0.82} L${x + s * 0.82},${y + s} H${x + s * 0.18} L${x},${y + s * 0.82} V${y + s * 0.18} Z`;
        return `M${x},${y} H${x + s} V${y + s} H${x} Z`;
    }

    function eyeHolePath(style, x, y, s) {
        if (style === 'circle' || style === 'thick' || style === 'ring' || style === 'drop') {
            const cx = x + s / 2, cy = y + s / 2, r = s / 2;
            return `M${cx},${cy} m-${r},0 a${r},${r} 0 1,0 ${r * 2},0 a${r},${r} 0 1,0 -${r * 2},0`;
        }
        if (style === 'rounded' || style === 'leaf') return roundedPath(x, y, s, s, s * 0.18, s * 0.18, s * 0.18, s * 0.18);
        if (style === 'extra' || style === 'squircle') return roundedPath(x, y, s, s, s * 0.36, s * 0.36, s * 0.36, s * 0.36);
        if (style === 'cut') return `M${x + s * 0.16},${y} H${x + s * 0.84} L${x + s},${y + s * 0.16} V${y + s * 0.84} L${x + s * 0.84},${y + s} H${x + s * 0.16} L${x},${y + s * 0.84} V${y + s * 0.16} Z`;
        return `M${x},${y} H${x + s} V${y + s} H${x} Z`;
    }

    function pupilPath(style, x, y, s) {
        const cx = x + s / 2, cy = y + s / 2;
        if (style === 'rounded') return roundedPath(x, y, s, s, s * 0.22, s * 0.22, s * 0.22, s * 0.22);
        if (style === 'circle' || style === 'dot') {
            const r = style === 'dot' ? s * 0.28 : s * 0.48;
            return `M${cx},${cy} m-${r},0 a${r},${r} 0 1,0 ${r * 2},0 a${r},${r} 0 1,0 -${r * 2},0`;
        }
        if (style === 'diamond') return diamondPath(x, y, s);
        if (style === 'star') return starPath(cx, cy, s * 0.5, 5, 0.42);
        if (style === 'plus') return plusPath(x, y, s);
        if (style === 'clover') {
            const r = s * 0.22;
            return [[cx, y + r + 1], [cx, y + s - r - 1], [x + r + 1, cy], [x + s - r - 1, cy]]
                .map(p => `M${p[0]},${p[1]} m-${r},0 a${r},${r} 0 1,0 ${r * 2},0 a${r},${r} 0 1,0 -${r * 2},0`).join(' ');
        }
        if (style === 'heart') return heartPath(x, y, s);
        if (style === 'sparkle') return starPath(cx, cy, s * 0.5, 4, 0.28);
        if (style === 'bars') {
            const h = s * 0.16, g = s * 0.12;
            return [0, 1, 2].map(i => roundedPath(x, y + g + i * (h + g), s, h, h / 2, h / 2, h / 2, h / 2)).join(' ');
        }
        if (style === 'octagon') return `M${x + s * 0.3},${y} H${x + s * 0.7} L${x + s},${y + s * 0.3} V${y + s * 0.7} L${x + s * 0.7},${y + s} H${x + s * 0.3} L${x},${y + s * 0.7} V${y + s * 0.3} Z`;
        return `M${x},${y} H${x + s} V${y + s} H${x} Z`;
    }

    function buildStyledQr(data, size, asSvg) {
        if (typeof QRCode === 'undefined' || !QRCode.create) throw new Error('QR library missing');
        const qr = QRCode.create(data, { errorCorrectionLevel: state.ecc || 'M' });
        const modules = qr.modules;
        const n = modules.size;
        const quiet = Math.max(0, parseInt(state.margin, 10) || 0);
        const total = n + quiet * 2;
        const moduleSize = size / total;
        const paths = [];

        function add(d, fill) {
            if (d) paths.push({ d: d, fill: fill });
        }

        for (let y = 0; y < n; y++) {
            for (let x = 0; x < n; x++) {
                if (finderOrigin(x, y, n) || !getBit(modules, x, y)) continue;
                const px = (x + quiet) * moduleSize;
                const py = (y + quiet) * moduleSize;
                add(modulePath(state.dot, px, py, moduleSize, {
                    t: getBit(modules, x, y - 1),
                    r: getBit(modules, x + 1, y),
                    b: getBit(modules, x, y + 1),
                    l: getBit(modules, x - 1, y)
                }), state.color);
            }
        }

        [[0, 0], [n - 7, 0], [0, n - 7]].forEach(function (pos) {
            const ox = (pos[0] + quiet) * moduleSize;
            const oy = (pos[1] + quiet) * moduleSize;
            const outer = moduleSize * 7;
            const holeN = state.eye === 'thick' ? 3.6 : (state.eye === 'ring' ? 5.4 : 5);
            const hole = moduleSize * holeN;
            const holePad = (7 - holeN) / 2 * moduleSize;
            const inner = moduleSize * 3;
            add(eyeOuterPath(state.eye, ox, oy, outer), state.color);
            add(eyeHolePath(state.eye, ox + holePad, oy + holePad, hole), state.bgcolor);
            add(pupilPath(state.pupil, ox + moduleSize * 2, oy + moduleSize * 2, inner), state.color);
        });

        if (asSvg) {
            const body = paths.map(p => `<path d="${p.d}" fill="${p.fill}"/>`).join('');
            return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}" width="${size}" height="${size}"><rect width="100%" height="100%" fill="${state.bgcolor}"/>${body}</svg>`;
        }

        const canvas = document.createElement('canvas');
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = state.bgcolor;
        ctx.fillRect(0, 0, size, size);
        paths.forEach(function (p) {
            ctx.fillStyle = p.fill;
            ctx.fill(new Path2D(p.d));
        });
        return canvas;
    }

    function miniIcon(fg, bg) {
        const cells = [1,0,1,1, 1,1,0,1, 0,1,1,0, 1,0,1,1];
        return `<span class="qr-mini" style="background:${bg}">${cells.map(c => `<i style="background:${c ? fg : 'transparent'}"></i>`).join('')}</span>`;
    }

    function shieldIcon(bars) {
        const marks = Array.from({ length: 4 }, (_, i) =>
            `<rect x="${6 + i * 3}" y="${16 - i * 2}" width="2" height="${3 + i * 2}" rx="0.5" fill="${i < bars ? 'currentColor' : 'currentColor'}" opacity="${i < bars ? 1 : 0.2}"/>`
        ).join('');
        return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><g fill="currentColor" stroke="none">${marks}</g></svg>`;
    }

    function formatIcon(id) {
        const map = {
            svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h6l6 6v10a2 2 0 01-2 2H6a2 2 0 01-2-2V6z"/><path stroke-linecap="round" stroke-width="1.8" d="M12 4v6h6"/></svg>',
            png: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="4" y="5" width="16" height="14" rx="2" stroke-width="1.8"/><circle cx="9" cy="11" r="1.5" fill="currentColor" stroke="none"/><path stroke-linecap="round" stroke-width="1.8" d="M5 17l4-4 3 3 3-4 4 5"/></svg>',
            gif: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="4" y="5" width="16" height="14" rx="2" stroke-width="1.8"/><path stroke-linecap="round" stroke-width="1.8" d="M8 10h3v4H8zM14 10v4M17 10v4"/></svg>',
            jpg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 8h4l2-2h4l2 2h4v10a2 2 0 01-2 2H6a2 2 0 01-2-2V8z"/><circle cx="12" cy="13" r="3" stroke-width="1.8"/></svg>',
            eps: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 4h7l6 6v10a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"/><path d="M14 4v6h6" stroke-width="1.8"/></svg>'
        };
        return map[id] || map.png;
    }

    function buildUrl(opts) {
        const size = opts.size || state.size;
        const format = opts.format || state.format;
        const params = new URLSearchParams({
            mode: 'qr',
            format: format,
            size: size + 'x' + size,
            margin: String(state.margin),
            ecc: state.ecc,
            color: hexToRgb(state.color),
            bgcolor: hexToRgb(state.bgcolor),
            charset_source: state.charsetSource,
            charset_target: state.charsetTarget,
            data: fullUrl
        });
        return 'api.php?' + params.toString();
    }

    function refreshPreview() {
        const canvas = document.getElementById('qrEditorCanvas');
        const img = document.getElementById('qrEditorImage');
        if (!fullUrl) return;
        const previewSize = Math.min(Math.max(state.size, 220), 400);
        try {
            const drawn = buildStyledQr(fullUrl, previewSize, false);
            const ctx = canvas.getContext('2d');
            canvas.width = drawn.width;
            canvas.height = drawn.height;
            ctx.drawImage(drawn, 0, 0);
            canvas.classList.remove('hidden');
            img.classList.add('hidden');
        } catch (e) {
            canvas.classList.add('hidden');
            img.classList.remove('hidden');
            img.src = buildUrl({ size: previewSize, format: 'svg' });
        }
        document.getElementById('qrEditorHint').textContent =
            state.format.toUpperCase() + ' · ' + state.size + '×' + state.size + ' · ECC ' + state.ecc;
    }

    function schedulePreview() {
        clearTimeout(timer);
        timer = setTimeout(refreshPreview, 40);
        syncActive();
    }

    function syncActive() {
        document.querySelectorAll('#qrPresets .qr-chip').forEach(el => {
            el.classList.toggle('is-active', el.dataset.color === state.color && el.dataset.bg === state.bgcolor);
        });
        document.querySelectorAll('#qrColors .qr-swatch').forEach(el => {
            el.classList.toggle('is-active', el.dataset.color === state.color);
        });
        document.querySelectorAll('#qrBgs .qr-swatch').forEach(el => {
            el.classList.toggle('is-active', el.dataset.color === state.bgcolor);
        });
        document.querySelectorAll('#qrEcc .qr-chip').forEach(el => {
            el.classList.toggle('is-active', el.dataset.id === state.ecc);
        });
        document.querySelectorAll('#qrFormats .qr-chip').forEach(el => {
            el.classList.toggle('is-active', el.dataset.id === state.format);
        });
        document.querySelectorAll('#qrDotStyles .qr-style-btn').forEach(el => {
            el.classList.toggle('is-active', el.dataset.id === state.dot);
        });
        document.querySelectorAll('#qrEyeStyles .qr-style-btn').forEach(el => {
            el.classList.toggle('is-active', el.dataset.id === state.eye);
        });
        document.querySelectorAll('#qrPupilStyles .qr-style-btn').forEach(el => {
            el.classList.toggle('is-active', el.dataset.id === state.pupil);
        });
        document.getElementById('qrSizeLabel').textContent = state.size + '×' + state.size;
        document.getElementById('qrMarginLabel').textContent = String(state.margin);
        document.getElementById('qrColorPicker').value = state.color;
        document.getElementById('qrBgPicker').value = state.bgcolor;
        document.getElementById('qrSize').value = state.size;
        document.getElementById('qrMargin').value = state.margin;
        document.getElementById('qrCharsetSource').value = state.charsetSource;
        document.getElementById('qrCharsetTarget').value = state.charsetTarget;
    }

    function mount() {
        if (ready) return;
        const presetsBox = document.getElementById('qrPresets');
        presets.forEach(p => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'qr-chip';
            btn.dataset.color = p.color;
            btn.dataset.bg = p.bgcolor;
            btn.innerHTML = `<span class="qr-swatch" style="width:28px;height:28px;border:0">${miniIcon(p.color, p.bgcolor)}</span><span>${p.name}</span>`;
            btn.onclick = () => { state.color = p.color; state.bgcolor = p.bgcolor; schedulePreview(); };
            presetsBox.appendChild(btn);
        });

        colors.forEach(c => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'qr-swatch';
            b.dataset.color = c;
            b.style.background = c;
            if (c === '#ffffff') b.style.boxShadow = 'inset 0 0 0 1px #d1d5db';
            b.onclick = () => { state.color = c; schedulePreview(); };
            document.getElementById('qrColors').appendChild(b);
        });

        bgs.forEach(c => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'qr-swatch';
            b.dataset.color = c;
            b.style.background = c;
            if (c === '#ffffff') b.style.boxShadow = 'inset 0 0 0 1px #d1d5db';
            b.onclick = () => { state.bgcolor = c; schedulePreview(); };
            document.getElementById('qrBgs').appendChild(b);
        });

        eccLevels.forEach(level => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'qr-chip';
            b.dataset.id = level.id;
            b.innerHTML = shieldIcon(level.bars) + '<span>' + level.name + '</span>';
            b.onclick = () => { state.ecc = level.id; schedulePreview(); };
            document.getElementById('qrEcc').appendChild(b);
        });

        formats.forEach(f => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'qr-chip';
            b.dataset.id = f.id;
            b.innerHTML = formatIcon(f.id) + '<span>' + f.name + '</span>';
            b.onclick = () => { state.format = f.id; schedulePreview(); };
            document.getElementById('qrFormats').appendChild(b);
        });

        function mountStyles(list, boxId, key) {
            const box = document.getElementById(boxId);
            list.forEach(item => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'qr-style-btn';
                b.dataset.id = item.id;
                b.title = item.id;
                b.innerHTML = styleIcon(item.icon);
                b.onclick = () => { state[key] = item.id; schedulePreview(); };
                box.appendChild(b);
            });
        }
        mountStyles(dotStyles, 'qrDotStyles', 'dot');
        mountStyles(eyeStyles, 'qrEyeStyles', 'eye');
        mountStyles(pupilStyles, 'qrPupilStyles', 'pupil');

        document.getElementById('qrColorPicker').addEventListener('input', function () {
            state.color = this.value; schedulePreview();
        });
        document.getElementById('qrBgPicker').addEventListener('input', function () {
            state.bgcolor = this.value; schedulePreview();
        });
        document.getElementById('qrSize').addEventListener('input', function () {
            state.size = parseInt(this.value, 10); syncActive();
        });
        document.getElementById('qrSize').addEventListener('change', schedulePreview);
        document.getElementById('qrMargin').addEventListener('input', function () {
            state.margin = parseInt(this.value, 10); syncActive();
        });
        document.getElementById('qrMargin').addEventListener('change', schedulePreview);
        document.getElementById('qrCharsetSource').addEventListener('change', function () {
            state.charsetSource = this.value; schedulePreview();
        });
        document.getElementById('qrCharsetTarget').addEventListener('change', function () {
            state.charsetTarget = this.value; schedulePreview();
        });

        document.getElementById('qrEditorModal').addEventListener('click', function (e) {
            if (e.target === this) close();
        });
        ready = true;
    }

    function open(code, url) {
        mount();
        shortCode = code;
        fullUrl = url;
        document.getElementById('qrEditorLink').textContent = url;
        document.getElementById('qrEditorModal').classList.remove('hidden');
        refreshPreview();
        syncActive();
    }

    function close() {
        document.getElementById('qrEditorModal').classList.add('hidden');
    }

    function reset() {
        state = Object.assign({}, defaults);
        schedulePreview();
    }

    function copy() {
        if (!fullUrl) return;
        navigator.clipboard.writeText(fullUrl).then(function () {
            if (typeof showNotification === 'function') showNotification('Ссылка скопирована', 'success');
        });
    }

    function download() {
        if (!fullUrl) return;
        const downloadSize = state.format === 'svg' || state.format === 'eps' ? Math.max(state.size, 280) : Math.max(state.size, 800);
        const a = document.createElement('a');
        a.download = 'qr-' + (shortCode || 'code') + '.' + (state.format === 'eps' ? 'svg' : state.format);
        try {
            if (state.format === 'svg' || state.format === 'eps') {
                const svg = buildStyledQr(fullUrl, downloadSize, true);
                a.href = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
            } else {
                const canvas = buildStyledQr(fullUrl, downloadSize, false);
                const mime = state.format === 'jpg' ? 'image/jpeg' : (state.format === 'gif' ? 'image/gif' : 'image/png');
                a.href = canvas.toDataURL(mime);
            }
        } catch (e) {
            a.href = buildUrl({ size: downloadSize, format: state.format === 'eps' ? 'eps' : 'png' });
        }
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') close();
    });

    return { open: open, close: close, reset: reset, copy: copy, download: download };
})();

function showQR(shortCode, fullUrl) { RELinkQR.open(shortCode, fullUrl); }
function showQRCode(shortCode, fullUrl) { RELinkQR.open(shortCode, fullUrl); }
function closeQR() { RELinkQR.close(); }
</script>
        <?php
    }
}
relink_qr_editor_markup();
