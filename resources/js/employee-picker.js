export function initializeEmployeePickers(root = document) {
    root.querySelectorAll('[data-bank-confirmation-form]').forEach((form) => {
        form.addEventListener('formdata', (event) => {
            const payload = collectRecipientPayload(event.formData);
            for (const key of [...event.formData.keys()]) {
                if (key.startsWith('recipients[')) event.formData.delete(key);
            }
            event.formData.set('recipient_payload', JSON.stringify(payload));
        });
    });
    root.querySelectorAll('[data-employee-picker]').forEach((picker) => {
        const search = picker.querySelector('[data-employee-search]');
        const results = picker.querySelector('[data-employee-results]');
        const selected = picker.querySelector('[data-employee-selected]');
        let timer;
        let controller;
        const close = () => { results.hidden = true; search.setAttribute('aria-expanded', 'false'); };
        const field = (key) => picker.querySelector(`[data-employee-field="${key}"]`);
        let previousNip = nipKey(field('nip')?.value ?? '');
        search.addEventListener('input', () => {
            clearTimeout(timer);
            controller?.abort();
            close();
            const keyword = search.value.trim();
            if (keyword.length < 2) return;
            timer = setTimeout(async () => {
                controller = new AbortController();
                try {
                    const url = new URL(picker.dataset.searchUrl, window.location.origin);
                    url.searchParams.set('q', keyword);
                    const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) throw new Error('search');
                    const employees = await response.json();
                    if (search.value.trim() !== keyword) return;
                    results.replaceChildren();
                    employees.forEach((employee) => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'block w-full break-words border-b border-slate-100 px-3 py-3 text-left text-sm hover:bg-sky-50 focus:bg-sky-50';
                        button.textContent = `${employee.name} / ${employee.nip}`;
                        button.addEventListener('click', () => {
                            ['id', 'nip', 'bank_version', 'bank_account_name', 'bank_account_number', 'bank_name'].forEach((key) => {
                                const input = field(key);
                                if (input) input.value = employee[key] ?? (key === 'bank_version' ? 0 : '');
                            });
                            selected.textContent = `${employee.name} / ${employee.nip}`;
                            previousNip = nipKey(field('nip')?.value ?? '');
                            const executor = document.getElementById(picker.dataset.executorTarget || '');
                            if (executor && !executor.value.trim()) executor.value = employee.name;
                            if (picker.dataset.statusTarget) applyEmployeeStatus(employee, document.getElementById(picker.dataset.statusTarget));
                            picker.querySelector('[data-employee-consent]').checked = false;
                            search.value = '';
                            close();
                        });
                        results.append(button);
                    });
                    if (!employees.length) {
                        const empty = document.createElement('p');
                        empty.className = 'px-3 py-3 text-sm text-slate-500';
                        empty.textContent = 'Pegawai tidak ditemukan';
                        results.append(empty);
                    }
                    results.hidden = false;
                    search.setAttribute('aria-expanded', 'true');
                } catch (error) {
                    if (error.name === 'AbortError') return;
                    selected.textContent = 'Pencarian belum tersedia. Coba kembali.';
                }
            }, 250);
        });
        field('nip')?.addEventListener('input', () => {
            const currentNip = nipKey(field('nip').value);
            if (currentNip === previousNip) return;
            previousNip = currentNip;
            clearEmployeeIdentity(field, picker.querySelector('[data-employee-consent]'));
            selected.textContent = '';
        });
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close();
            if (event.key === 'ArrowDown' && !results.hidden) { event.preventDefault(); results.querySelector('button')?.focus(); }
        });
        picker.addEventListener('focusout', (event) => { if (!picker.contains(event.relatedTarget)) close(); });
        root.addEventListener('click', (event) => { if (!picker.contains(event.target)) close(); });
    });
}

function nipKey(value) {
    return value.replace(/[\s\p{Z}\u0085\u200B\uFEFF]+/gu, '');
}

export function applyEmployeeStatus(employee, input) {
    const status = employee.employee_status;
    if (!input || !['PNS', 'PPPK', 'Disetarakan'].includes(status) || input.value === status) return;
    input.value = status;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

export function collectRecipientPayload(formData) {
    const recipients = {};
    for (const [name, value] of formData) {
        const match = name.match(/^recipients\[(\d+)\]\[([a-z_]+)\]$/);
        if (!match) continue;
        recipients[match[1]] ??= {};
        recipients[match[1]][match[2]] = String(value);
    }
    return recipients;
}

export function clearEmployeeIdentity(field, consent) {
    for (const key of ['id', 'bank_account_name', 'bank_account_number', 'bank_name']) {
        if (field(key)) field(key).value = '';
    }
    if (field('bank_version')) field('bank_version').value = 0;
    consent.checked = false;
}
