const CX = 600;
const CY = 600;
const RX = 470;
const RY = 160;
const LOGO_SCALE = 0.8;
const PULSE = 0.06;
const TAIL = 2.4;
const WIDTH = 52;
const STEPS = 60;
const TAU = Math.PI * 2;

const SELECTOR = '[data-oathost-loader]';
const loaders = new Map();
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

let observer = null;
let frameId = null;

function ribbon(head, from, to) {
    const a = [];
    const b = [];

    for (let i = 0; i <= STEPS; i += 1) {
        const k = i / STEPS;
        const t = head + TAIL * (1 - k);
        const x = CX + RX * Math.cos(t);
        const y = CY + RY * Math.sin(t);

        let nx = RY * Math.cos(t);
        let ny = RX * Math.sin(t);
        const length = Math.hypot(nx, ny) || 1;
        nx /= length;
        ny /= length;

        const w = WIDTH * Math.pow(k, 0.8) * (1 + 0.2 * Math.sin(t));

        a.push(`${(x + nx * w * from).toFixed(2)},${(y + ny * w * from).toFixed(2)}`);
        b.unshift(`${(x + nx * w * to).toFixed(2)},${(y + ny * w * to).toFixed(2)}`);
    }

    return `M${a.concat(b).join('L')}Z`;
}

function draw(state) {
    const head = state.angle;
    const scale = LOGO_SCALE * (1 + PULSE * Math.sin(head));

    state.trail.setAttribute('d', ribbon(head, -0.5, 0.5));
    state.shine.setAttribute('d', ribbon(head, -0.3, -0.16));
    state.mask.setAttribute('r', (372 * scale).toFixed(2));
    state.logo.setAttribute('transform', `translate(${CX} ${CY}) scale(${scale.toFixed(5)}) translate(${-CX} ${-CY})`);

    const x = CX + RX * Math.cos(head);
    const y = CY + RY * Math.sin(head);
    const size = 1 + 0.2 * Math.sin(head);

    state.head.setAttribute('transform', `translate(${x.toFixed(2)} ${y.toFixed(2)}) scale(${size.toFixed(5)})`);
}

function frame(now) {
    frameId = null;
    let active = false;

    for (const [root, state] of loaders) {
        if (!root.isConnected) {
            loaders.delete(root);
            observer?.unobserve(root);
            continue;
        }

        if (state.reduced || !state.visible) {
            continue;
        }

        const delta = Math.min(Math.max(now - state.last, 0), 250);
        state.last = now;
        state.angle -= (delta / (state.duration * 1000)) * TAU;
        draw(state);
        active = true;
    }

    if (active) {
        frameId = window.requestAnimationFrame(frame);
    }
}

function ensureLoop() {
    if (frameId !== null) {
        return;
    }

    for (const state of loaders.values()) {
        if (state.root.isConnected && state.visible && !state.reduced) {
            frameId = window.requestAnimationFrame(frame);
            return;
        }
    }
}

function register(element) {
    if (element.dataset.oathostBound === 'true') {
        return;
    }

    const trail = element.querySelector('[data-oathost-trail]');
    const shine = element.querySelector('[data-oathost-shine]');
    const head = element.querySelector('[data-oathost-head]');
    const logo = element.querySelector('[data-oathost-logo]');
    const mask = element.querySelector('[data-oathost-mask-circle]');

    if (!trail || !shine || !head || !logo || !mask) {
        return;
    }

    element.dataset.oathostBound = 'true';

    const duration = Number.parseFloat(element.dataset.oathostDuration ?? '');
    const state = {
        root: element,
        trail,
        shine,
        head,
        logo,
        mask,
        duration: Number.isFinite(duration) && duration > 0 ? duration : 2,
        angle: 0.15,
        visible: true,
        reduced: reducedMotion.matches,
        last: performance.now(),
    };

    draw(state);

    element.querySelectorAll('[data-oathost-comet-layer]').forEach((layer) => {
        layer.removeAttribute('opacity');
    });

    loaders.set(element, state);

    if (observer) {
        observer.observe(element);
    }

    ensureLoop();
}

function scan(node) {
    if (!(node instanceof Element)) {
        return;
    }

    if (node.matches(SELECTOR)) {
        register(node);
    }

    node.querySelectorAll(SELECTOR).forEach(register);
}

function start() {
    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                const state = loaders.get(entry.target);

                if (!state) {
                    continue;
                }

                state.visible = entry.isIntersecting;

                if (state.visible) {
                    state.last = performance.now();
                    ensureLoop();
                }
            }
        }, { rootMargin: '48px' });

        document.querySelectorAll(SELECTOR).forEach(register);
    } else {
        document.querySelectorAll(SELECTOR).forEach(register);
    }

    const mutations = new MutationObserver((records) => {
        for (const record of records) {
            record.addedNodes.forEach(scan);
        }
    });

    mutations.observe(document.documentElement, { childList: true, subtree: true });

    const onMotionChange = () => {
        for (const state of loaders.values()) {
            state.reduced = reducedMotion.matches;

            if (state.reduced) {
                draw(state);
            } else {
                state.last = performance.now();
            }
        }

        ensureLoop();
    };

    if (typeof reducedMotion.addEventListener === 'function') {
        reducedMotion.addEventListener('change', onMotionChange);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true });
} else {
    start();
}
