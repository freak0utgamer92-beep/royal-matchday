(() => {
    'use strict';

    const patched = new WeakMap();
    const pending = new Set();
    const controls = 'input:not([type=hidden]), select, option, optgroup, textarea, button';
    const ignored = 'script, style, template, noscript, svg, canvas, .number-editor-source';
    let scheduled = false;

    function rgb(value) {
        const values = value.match(/[\d.]+/g);
        if (!values || values.length < 3 || !/^rgba?\(/.test(value)) return null;
        const [r, g, b, a = 1] = values.map(Number);
        return [r, g, b, a];
    }

    function isWarm(color) {
        if (!color) return false;
        const [r, g, b, opacity] = color;
        const difference = r - b;
        return opacity > 0 && r >= g && difference > 17 &&
            (g - b) / difference >= 0.36 && (g - b) / difference <= 1;
    }

    function over(top, bottom) {
        const opacity = top[3] + bottom[3] * (1 - top[3]);
        if (!opacity) return [0, 0, 0, 0];
        return [
            ...top.slice(0, 3).map((channel, i) => (channel * top[3] + bottom[i] * bottom[3] * (1 - top[3])) / opacity),
            opacity
        ];
    }

    function isDark(element, styles, backgrounds) {
        let result = [0, 0, 0, 0];
        for (let parent = element; parent && result[3] < 0.95; parent = parent.parentElement) {
            let surface = backgrounds.get(parent);
            if (!surface) {
                let style = styles.get(parent);
                if (!style) styles.set(parent, style = getComputedStyle(parent));
                surface = rgb(style.backgroundColor) || [0, 0, 0, 0];
                if (style.backgroundImage.includes('gradient(')) {
                    const gradient = style.backgroundImage.split(/\),\s*url\(/)[0];
                    const stops = (gradient.match(/rgba?\([^)]*\)/g) || []).map(rgb).filter(Boolean);
                    if (stops.length) {
                        const average = stops[0].map((_, index) => stops.reduce((sum, item) => sum + item[index], 0) / stops.length);
                        surface = over(average, surface);
                    }
                }
                backgrounds.set(parent, surface);
            }
            result = over(result, surface);
        }
        const channels = over(result, [255, 255, 255, 1]).slice(0, 3).map(channel => {
            const value = channel / 255;
            return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2] < 0.19;
    }

    function needsCheck(element) {
        return !element.matches(ignored) && (patched.has(element) || element.matches(controls) ||
            Array.from(element.childNodes).some(node => node.nodeType === 3 && node.data.trim()));
    }

    function collect(root, elements) {
        if (!root.isConnected || root.matches(ignored)) return;
        if (needsCheck(root)) elements.add(root);
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT, node =>
            node.matches(ignored) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT
        );
        while (walker.nextNode()) {
            if (needsCheck(walker.currentNode)) elements.add(walker.currentNode);
        }
    }

    function run() {
        scheduled = false;
        const elements = new Set();
        for (const root of pending) collect(root, elements);
        pending.clear();

        // Remove only overrides we own, so class and background changes can be evaluated again.
        for (const element of elements) {
            const previous = patched.get(element);
            if (!previous) continue;
            for (const [name, before, priority, applied] of previous) {
                if (element.style.getPropertyValue(name) !== applied || element.style.getPropertyPriority(name) !== 'important') continue;
                if (before) element.style.setProperty(name, before, priority);
                else element.style.removeProperty(name);
            }
            patched.delete(element);
        }

        const styles = new WeakMap();
        const backgrounds = new WeakMap();
        const changes = [];
        for (const element of elements) {
            let style = styles.get(element);
            if (!style) styles.set(element, style = getComputedStyle(element));
            const color = isWarm(rgb(style.color));
            const fill = isWarm(rgb(style.webkitTextFillColor));
            if (color || fill) changes.push([element, color, fill, isDark(element, styles, backgrounds) ? '#fff' : '#111']);
        }
        for (const [element, color, fill, applied] of changes) {
            const originals = [];
            for (const name of [...(color ? ['color'] : []), ...(fill ? ['-webkit-text-fill-color'] : [])]) {
                originals.push([name, element.style.getPropertyValue(name), element.style.getPropertyPriority(name), applied]);
                element.style.setProperty(name, applied, 'important');
                originals[originals.length - 1][3] = element.style.getPropertyValue(name);
            }
            patched.set(element, originals);
        }
    }

    function queue(root) {
        if (!root || root.nodeType !== 1) return;
        pending.add(root);
        if (!scheduled) {
            scheduled = true;
            requestAnimationFrame(run);
        }
    }

    function start() {
        queue(document.body);
        for (const event of ['pointerover', 'pointerout', 'focusin', 'focusout']) {
            document.body.addEventListener(event, interaction => {
                queue(interaction.target.closest?.('a, button, input, select, textarea'));
            });
        }
        new MutationObserver(records => {
            for (const record of records) {
                if (record.type === 'attributes') {
                    queue(record.target);
                } else if (record.type === 'characterData') {
                    queue(record.target.parentElement);
                } else {
                    for (const node of record.addedNodes) queue(node.nodeType === 3 ? node.parentElement : node);
                }
            }
        }).observe(document.body, {
            subtree: true, childList: true, characterData: true, attributes: true,
            attributeFilter: ['class', 'open', 'hidden', 'aria-selected', 'aria-current'],
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();

