(() => {
    'use strict';

    const shop = document.querySelector('.fmshop');
    const banner = shop?.querySelector('.fmshop-banner-image');
    if (banner) {
        const restoreBanner = () => {
            if (banner.getAttribute('src') !== banner.dataset.fallback) banner.src = banner.dataset.fallback;
        };
        banner.addEventListener('error', restoreBanner);
        if (banner.complete && !banner.naturalWidth) restoreBanner();
    }

    function canvasFor(image, width = image.naturalWidth, height = image.naturalHeight) {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d', {willReadFrequently: true});
        context.drawImage(image, 0, 0, width, height);
        return {canvas, context, pixels: context.getImageData(0, 0, width, height)};
    }

    async function loadImage(url) {
        const image = new Image();
        image.src = url;
        await image.decode();
        return image;
    }

    function crestPalette(image) {
        const size = 64;
        const {pixels} = canvasFor(image, size, size);
        const buckets = Array.from({length: 12}, () => ({weight: 0, rgb: [0, 0, 0]}));
        const {data} = pixels;
        for (let i = 0; i < data.length; i += 4) {
            const [r, g, b, alpha] = data.subarray(i, i + 4);
            const high = Math.max(r, g, b);
            const chroma = high - Math.min(r, g, b);
            if (alpha < 190 || chroma < 36) continue;

            const hue = high === r ? (g - b) / chroma
                : high === g ? 2 + (b - r) / chroma
                : 4 + (r - g) / chroma;
            const bucket = buckets[(Math.round(hue * 2) + 12) % 12];
            const x = (i / 4 % size - size / 2) / (size / 2);
            const y = (Math.floor(i / 4 / size) - size / 2) / (size / 2);
            // The border tends to represent club colors better than the crest's inner symbols.
            const weight = chroma * (0.25 + Math.min(1, x * x + y * y) ** 2 * 3);
            bucket.weight += weight;
            bucket.rgb[0] += weight * r;
            bucket.rgb[1] += weight * g;
            bucket.rgb[2] += weight * b;
        }
        return buckets.sort((a, b) => b.weight - a.weight)
            .filter(bucket => bucket.weight > 0)
            .map(bucket => bucket.rgb.map(value => Math.round(value / bucket.weight)));
    }

    async function paintProducts(art) {
        const {shopPrimary, shopSecondary, shopCrest, shopProductSheet} = shop.dataset;
        let primary = shopPrimary ? shopPrimary.split(',').map(Number) : null;
        let secondary = shopSecondary ? shopSecondary.split(',').map(Number) : null;
        if (!primary && shopCrest) {
            try {
                [primary, secondary] = crestPalette(await loadImage(shopCrest));
            } catch {
                // The neutral templates are also used for clubs without a readable crest.
            }
        }
        if (!primary) return;
        shop.style.setProperty('--fmshop-club-secondary', `rgb(${secondary || primary})`);
        if (!art) return;

        const {canvas, context, pixels} = canvasFor(await loadImage(shopProductSheet));
        const {data} = pixels;
        for (let i = 0; i < data.length; i += 4) {
            const r = data[i];
            const g = data[i + 1];
            const b = data[i + 2];
            const mask = Math.min(1, Math.max(0, (b - r - 8) / 30));
            if (!mask || b <= g) continue;
            const light = 0.2126 * r + 0.7152 * g + 0.0722 * b;
            const shade = Math.min(1, light / 74);
            const highlight = Math.max(0, (light - 74) / 181);
            for (let channel = 0; channel < 3; channel++) {
                const colored = primary[channel] * shade + (255 - primary[channel]) * highlight;
                data[i + channel] = data[i + channel] * (1 - mask) + colored * mask;
            }
        }
        context.putImageData(pixels, 0, 0);
        canvas.toBlob(blob => {
            if (!blob) return;
            shop.style.setProperty('--fmshop-colored-sheet', `url("${URL.createObjectURL(blob)}")`);
            shop.setAttribute('data-art-colored', '');
        });
    }

    if (shop?.querySelector('.fmshop-product-image')) {
        paintProducts(shop.querySelector('.fmshop-product-art')).catch(() => {
            // Leave the neutral stylesheet image visible if the template cannot be painted.
        });
    }

    const currency = new Intl.NumberFormat('de-DE', {style:'currency', currency:'EUR', maximumFractionDigits:2});
    const number = new Intl.NumberFormat('de-DE');
    const production = document.querySelector('.fmshop-production');
    if (production) {
        const refresh = () => {
            const option = production.elements.product_id.selectedOptions[0];
            if (!option) return;
            const picker=production.querySelector('[data-personalized-player]');
            if (picker) {
                const show=option.dataset.personalized==='1';
                picker.hidden=!show;
                production.elements.player_id.disabled=!show;
                production.elements.player_id.required=show;
                if (!show) production.elements.player_id.value='';
            }
            const quantity = Math.max(0, Number(production.elements.quantity.value) || 0);
            const {unit, price, stock, hours, forecast} = option.dataset;
            const cost = Math.max(1, Math.round(quantity * Number(unit)));
            const revenue = quantity * Number(price);
            const duration = Math.max(1, Math.ceil(Number(hours) * (.5 + Math.sqrt(quantity / 1000) * .5) / Number(production.dataset.speed)));
            const values = {
                stock:number.format(stock), forecast:number.format(forecast), hours:number.format(duration)+' Std.',
                unit:currency.format(unit), cost:currency.format(cost), revenue:currency.format(revenue),
                profit:currency.format(revenue-cost)
            };
            for (const [key, value] of Object.entries(values)) production.querySelector('[data-preview="'+key+'"]').textContent=value;
            production.querySelector('[data-advice]').textContent=Number(stock)+quantity>Number(forecast)
                ? 'Der Bestand nach Produktion übersteigt den aktuellen Nachfrageindikator.'
                : 'Die geplante Gesamtmenge liegt im Bereich des Nachfrageindikators.';
        };
        production.addEventListener('input', refresh);
        production.addEventListener('change', refresh);
        refresh();
    }
    document.querySelectorAll('.fmshop-price-preview').forEach(form => {
        const output = form.querySelector('[data-price-preview]');
        const input = form.querySelector('input[type=number]');
        const refresh = () => {
            const price = Number(input.value);
            const ratio = Math.max(.1, price / Math.max(1, Number(form.dataset.reference)));
            const factor = Math.max(.12, Math.min(1.5, ratio ** -1.55));
            const units = Math.min(Number(form.dataset.stock), Math.max(0, Math.round(form.dataset.demand * factor)));
            output.textContent = 'Preiswirkung im Modell: ' + number.format(units) + ' Stück · ' +
                currency.format(units * (price - Number(form.dataset.cost))) + ' Deckungsbeitrag';
        };
        form.addEventListener('input', refresh);
        refresh();
    });
    const buttons = Array.from(document.querySelectorAll('[data-shop-layout]'));
    for (const button of buttons) button.addEventListener('click', () => {
        for (const item of buttons) item.setAttribute('aria-pressed', String(item === button));
        document.querySelectorAll('[data-shop-view]').forEach(view => {
            view.hidden = view.dataset.shopView !== button.dataset.shopLayout;
        });
    });
})();

