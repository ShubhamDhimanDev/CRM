/**
 * Keeps the root view's `<style id="brand-tokens">` in step with the shared
 * `brand.themeCss` prop, so a colour saved in the admin panel shows on the
 * next Inertia visit without a full reload (TASK-0022).
 *
 * The CSS is built on the server from validated `#RRGGBB` colours only; it
 * is checked against that shape again here and set as text, never as HTML.
 */

const STYLE_ID = 'brand-tokens';

const THEME_CSS = /^(html(\.dark)?:root\{(--[a-z0-9-]+:#[0-9A-F]{6};)*\})*$/;

export function applyBrandTheme(themeCss: unknown): void {
    if (typeof themeCss !== 'string' || !THEME_CSS.test(themeCss)) {
        return;
    }

    let style = document.getElementById(STYLE_ID);

    if (!(style instanceof HTMLStyleElement)) {
        style = document.createElement('style');
        style.id = STYLE_ID;
        document.head.appendChild(style);
    }

    if (style.textContent !== themeCss) {
        style.textContent = themeCss;
    }
}
