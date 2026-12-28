const FORM_SELECTOR = '[data-domain-availability-form]';
const DEBOUNCE_MS = 450;

function initializeDomainAvailability(form) {
    const domainInput = form.querySelector('[data-domain-name]');
    const status = form.querySelector('[data-domain-status]');
    const submit = form.querySelector('[data-domain-submit]');
    const domainOption = form.querySelector('[data-domain-option]');
    const transferButton = form.querySelector('[data-domain-transfer-button]');
    const transferFields = form.querySelector('[data-domain-epp-fields]');
    const eppInput = form.querySelector('[data-domain-epp]');
    const checkUrl = form.dataset.domainAvailabilityUrl;
    const mode = form.dataset.domainMode || 'hosting';

    if (!domainInput || !status || !submit || !checkUrl) {
        return;
    }

    let result = null;
    let timer = null;
    let request = null;
    let requestVersion = 0;
    let transferSelected = false;
    let existingDomainSelected = false;

    function setStatus(message, tone = 'muted') {
        status.textContent = message;
        status.classList.toggle('text-success', tone === 'success');
        status.classList.toggle('text-warning', tone === 'warning');
        status.classList.toggle('text-error', tone === 'error');
        status.classList.toggle('text-on-surface-variant', tone === 'muted');
    }

    function setTransferFields(visible) {
        if (transferFields) {
            transferFields.hidden = !visible;
        }

        if (eppInput) {
            eppInput.disabled = !visible;
            eppInput.required = visible;
        }
    }

    function currentDomainIsChecked() {
        return result?.domain === domainInput.value.trim().toLowerCase();
    }

    function canSubmit() {
        if (!currentDomainIsChecked() || !result) {
            return false;
        }

        if (mode === 'transfer') {
            return result.supported
                && result.available === false
                && result.can_transfer
                && Boolean(eppInput?.value.trim());
        }

        if (transferSelected) {
            return result.supported
                && result.available === false
                && result.can_transfer
                && Boolean(eppInput?.value.trim());
        }

        if (existingDomainSelected) {
            return result.available === false && result.can_use_existing === true;
        }

        return result.supported && result.available === true && result.can_register;
    }

    function updateSubmitState() {
        submit.disabled = !canSubmit();
    }

    function resetResult(message = 'Enter a domain name to check availability.') {
        result = null;
        transferSelected = false;
        existingDomainSelected = false;

        if (domainOption) {
            domainOption.value = '';
        }

        if (transferButton) {
            transferButton.hidden = true;
        }

        if (eppInput) {
            eppInput.value = '';
        }

        setTransferFields(false);
        updateSubmitState();
        setStatus(message);
    }

    async function checkDomain() {
        const domain = domainInput.value.trim().toLowerCase();

        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }

        if (domain === '') {
            resetResult();
            return;
        }

        request?.abort();
        request = new AbortController();
        const version = ++requestVersion;
        result = null;
        updateSubmitState();
        setStatus('Checking availability…');

        const url = new URL(checkUrl, window.location.href);
        url.searchParams.set('domain_name', domain);

        try {
            const response = await window.fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: request.signal,
            });
            const payload = await response.json().catch(() => null);

            if (version !== requestVersion) {
                return;
            }

            if (!response.ok || !payload || payload.ok !== true) {
                const message = payload?.message ?? payload?.errors?.domain_name?.[0];
                setStatus(message || 'Availability could not be checked. Try again.', 'error');
                return;
            }

            result = payload;

            const canUseExistingDomain = mode === 'hosting' && payload.can_use_existing === true;

            if (!payload.supported && !canUseExistingDomain) {
                setStatus(payload.message || 'This domain extension is not supported.', 'warning');
                return;
            }

            if (mode === 'transfer') {
                if (payload.available === false && payload.can_transfer) {
                    transferSelected = true;
                    if (domainOption) {
                        domainOption.value = 'transfer';
                    }
                    setTransferFields(true);
                    const transferPrice = payload.transfer_price
                        ? ` One year: ${payload.transfer_price} ${payload.currency_code}.`
                        : '';
                    setStatus(`Transfer is supported for ${domain}.${transferPrice} Enter its EPP/Auth code to continue.`, 'success');
                } else if (payload.available === true) {
                    setStatus('This domain appears available to register, so it cannot be transferred.', 'warning');
                } else {
                    setStatus('This extension is not currently configured for transfer.', 'warning');
                }

                updateSubmitState();
                return;
            }

            if (payload.available === true && payload.can_register) {
                existingDomainSelected = false;
                if (domainOption) {
                    domainOption.value = 'register';
                }
                const price = payload.register_price
                    ? ` One year: ${payload.register_price} ${payload.currency_code}.`
                    : '';
                setStatus(`${domain} is available to register.${price}`, 'success');
            } else if (payload.available === false && canUseExistingDomain) {
                existingDomainSelected = true;
                if (domainOption) {
                    domainOption.value = 'owndomain';
                }
                if (transferButton) {
                    transferButton.hidden = ! payload.can_transfer;
                }
                setTransferFields(false);
                if (eppInput) {
                    eppInput.value = '';
                }
                const transferMessage = payload.can_transfer ? ' You can also transfer it to Oathost if you want to move registrars.' : '';
                setStatus(`${domain} is registered and will be linked to your hosting plan.${transferMessage}`, 'success');
            } else if (payload.available === false && payload.can_transfer) {
                if (transferButton) {
                    transferButton.hidden = false;
                }
                setStatus(`${domain} is already registered. You can transfer it to Oathost.`, 'warning');
            } else if (payload.available === true) {
                setStatus('One-year registration pricing is unavailable for this extension.', 'warning');
            } else {
                setStatus('This domain is already registered and cannot be transferred through this extension.', 'warning');
            }

            updateSubmitState();
        } catch (error) {
            if (error?.name === 'AbortError' || version !== requestVersion) {
                return;
            }

            setStatus('Availability could not be checked. Try again.', 'error');
        }
    }

    domainInput.addEventListener('input', () => {
        request?.abort();

        if (timer !== null) {
            window.clearTimeout(timer);
        }

        resetResult('Checking domain availability…');
        timer = window.setTimeout(() => {
            void checkDomain();
        }, DEBOUNCE_MS);
    });

    domainInput.addEventListener('blur', () => {
        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }

        if (domainInput.value.trim() !== '' && ! currentDomainIsChecked()) {
            void checkDomain();
        }
    });

    transferButton?.addEventListener('click', () => {
        if (!result || result.available !== false || !result.can_transfer) {
            return;
        }

        transferSelected = true;
        existingDomainSelected = false;
        if (domainOption) {
            domainOption.value = 'transfer';
        }
        setTransferFields(true);
        setStatus(`Enter the EPP/Auth code for ${result.domain} to transfer it with this hosting plan.`, 'warning');
        updateSubmitState();
        eppInput?.focus();
    });

    eppInput?.addEventListener('input', updateSubmitState);

    form.addEventListener('submit', (event) => {
        if (!canSubmit()) {
            event.preventDefault();

            if (!currentDomainIsChecked()) {
                void checkDomain();
            } else if (transferSelected && !eppInput?.value.trim()) {
                setStatus('Enter the EPP/Auth code to continue the transfer.', 'error');
                eppInput?.focus();
            }
        }
    });

    setTransferFields(false);
    updateSubmitState();

    if (domainInput.value.trim() !== '') {
        void checkDomain();
    }
}

function initializeAllDomainAvailabilityForms() {
    document.querySelectorAll(FORM_SELECTOR).forEach(initializeDomainAvailability);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeAllDomainAvailabilityForms, { once: true });
} else {
    initializeAllDomainAvailabilityForms();
}
