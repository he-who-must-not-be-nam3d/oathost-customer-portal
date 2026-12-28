const PAGE_LOADING_EVENT = 'oathost:page-loading';
const PAGE_LOADING_TIMEOUT = 90000;

let pageLoadingTimer = null;

function dispatchPageLoading(loading) {
    window.dispatchEvent(new CustomEvent(PAGE_LOADING_EVENT, { detail: { loading } }));
}

function setPageLoading(loading) {
    if (pageLoadingTimer !== null) {
        window.clearTimeout(pageLoadingTimer);
        pageLoadingTimer = null;
    }

    dispatchPageLoading(loading);

    if (loading) {
        pageLoadingTimer = window.setTimeout(() => {
            pageLoadingTimer = null;
            resetLoadingStates();
        }, PAGE_LOADING_TIMEOUT);
    }
}

function clearPageLoadingTimer() {
    if (pageLoadingTimer !== null) {
        window.clearTimeout(pageLoadingTimer);
        pageLoadingTimer = null;
    }
}

function resetLoadingStates() {
    document.querySelectorAll('[data-oathost-loading-disabled="true"]').forEach((element) => {
        if ('disabled' in element) {
            element.disabled = false;
        }

        element.removeAttribute('data-oathost-loading-disabled');
    });

    document.querySelectorAll('[data-loading="true"]').forEach((element) => {
        element.removeAttribute('data-loading');
        element.removeAttribute('aria-busy');
    });

    document.querySelectorAll('form[data-oathost-submitting="true"]').forEach((form) => {
        form.removeAttribute('data-oathost-submitting');
    });

    setPageLoading(false);
}

function isInternalNavigation(anchor, event) {
    if (!(anchor instanceof HTMLAnchorElement)) {
        return false;
    }

    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return false;
    }

    if (anchor.hasAttribute('download') || anchor.hasAttribute('data-no-page-loading')) {
        return false;
    }

    const target = anchor.getAttribute('target');

    if (target && target.toLowerCase() !== '_self') {
        return false;
    }

    const href = anchor.getAttribute('href');

    if (!href || href.startsWith('#') || /^(mailto:|tel:|javascript:)/i.test(href)) {
        return false;
    }

    let url;

    try {
        url = new URL(anchor.href, window.location.href);
    } catch (error) {
        return false;
    }

    if (url.origin !== window.location.origin) {
        return false;
    }

    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '') {
        return false;
    }

    return true;
}

function markSubmitterLoading(submitter) {
    if (!(submitter instanceof HTMLElement)) {
        return;
    }

    submitter.dataset.loading = 'true';
    submitter.setAttribute('aria-busy', 'true');

    window.setTimeout(() => {
        if (!('disabled' in submitter) || submitter.disabled) {
            return;
        }

        submitter.disabled = true;
        submitter.dataset.oathostLoadingDisabled = 'true';
    }, 0);
}

document.addEventListener('click', (event) => {
    const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;

    if (isInternalNavigation(anchor, event)) {
        setPageLoading(true);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) {
        return;
    }

    if (form.hasAttribute('wire:submit') || form.hasAttribute('data-no-page-loading')) {
        return;
    }

    const method = (form.getAttribute('method') || 'get').toLowerCase();

    if (method === 'get') {
        setPageLoading(true);

        return;
    }

    if (form.dataset.oathostSubmitting === 'true') {
        event.preventDefault();

        return;
    }

    const submitter = event.submitter instanceof HTMLElement
        ? event.submitter
        : form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');

    if (submitter instanceof HTMLElement && submitter.hasAttribute('formtarget')) {
        const formTarget = submitter.getAttribute('formtarget');

        if (formTarget && formTarget.toLowerCase() !== '_self') {
            return;
        }
    }

    form.dataset.oathostSubmitting = 'true';
    setPageLoading(true);
    markSubmitterLoading(submitter);
});

window.addEventListener('pageshow', resetLoadingStates);
window.addEventListener('pagehide', clearPageLoadingTimer);
