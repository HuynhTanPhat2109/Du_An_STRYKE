(() => {
    'use strict';
    if (typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') return;

    const openers = new WeakMap();
    const requests = new WeakMap();
    const saving = new WeakSet();
    const fragmentHeader = { 'X-Admin-Form-Fragment': '1' };

    function open(dialog, trigger) {
        openers.set(dialog, trigger.closest('[data-row-actions]')?.querySelector('summary') ?? trigger);
        if (dialog.matches('[data-delete-modal]')) {
            document.dispatchEvent(new Event('workspace:close-row-menu'));
        }
        dialog.showModal();
    }

    function feedback(dialog, status = '', error = '') {
        for (const [name, message] of [['status', status], ['error', error]]) {
            const node = dialog.querySelector('[data-form-modal-' + name + ']');
            node.textContent = message;
            node.hidden = !message;
        }
    }

    // Tải và chèn biểu mẫu trước khi hiển thị Modal.
    async function displayFragment(dialog, response, signal) {
        if (response.headers.get('X-Admin-Form-Fragment') !== '1') {
            throw new Error('Unexpected form response');
        }

        const html = new DOMParser().parseFromString(
            await response.text(),
            'text/html'
        );

        const fragment = html.querySelector('[data-form-fragment]');

        const blockedDelete = dialog.matches('[data-delete-modal]')
            && fragment?.matches('[data-delete-blocked]')
            && !fragment.querySelector('form');
        if (!fragment?.querySelector('form') && !blockedDelete) {
            throw new Error('Missing form');
        }

        if (signal?.aborted || (!signal && !dialog.open)) {
            return false;
        }

        dialog.querySelector('[data-form-modal-title]').textContent =
            fragment.dataset.formTitle;

        dialog.querySelector('[data-form-modal-content]').replaceChildren(fragment);
        fragment.dispatchEvent(new Event('workspace:form-rendered', { bubbles: true }));

        feedback(dialog);

        return true;
    }

    // Focus trường lỗi hoặc trường nhập liệu đầu tiên mà không cuộn trang.
    function focusForm(dialog) {
        const content = dialog.querySelector('[data-form-modal-content]');

        const target = dialog.matches('[data-delete-modal]')
            ? content.querySelector('[data-panel-close]')
            : content.querySelector('[aria-invalid="true"]') ??
                content.querySelector('form input:not([type="hidden"]):not(:disabled)');

        target?.focus({ preventScroll: true });
    }

    document.querySelectorAll('[data-filter-drawer], [data-form-modal]').forEach(dialog => {
        if (dialog.matches('[data-filter-drawer]')) {
            dialog.close();
            dialog.classList.add('is-enhanced');
        }
        dialog.addEventListener('cancel', event => { if (saving.has(dialog)) event.preventDefault(); });
        dialog.addEventListener('close', () => {
            // Hủy request còn tồn tại và trả focus về phần tử mở panel.
            if (dialog.open) return;
            requests.get(dialog)?.abort();
            if (dialog.matches('[data-filter-drawer]')) {
                // Bỏ các thay đổi chưa áp dụng và đồng bộ lại các khoảng đã lọc.
                dialog.querySelector('form').reset();
                dialog.querySelectorAll('[data-range-value]').forEach(input => input.dispatchEvent(new Event('input')));
            }
            if (dialog.matches('[data-delete-modal]')) {
                dialog.querySelector('[data-form-modal-content]').replaceChildren();
            }
            openers.get(dialog)?.focus({ preventScroll: true });
        });
    });
    document.querySelectorAll('[data-filter-drawer-open]').forEach(button => { button.hidden = false; });

    // Thanh trượt biểu diễn khoảng đang lọc. Giá trị GET chỉ đổi khi kéo hoặc nhập.
    document.querySelectorAll('[data-filter-range]').forEach(group => {
        const [from, to] = group.querySelectorAll('[data-range-value]');
        const control = group.querySelector('[data-range-control]');
        const summary = group.querySelector('[data-range-summary]');
        const sliders = [...group.querySelectorAll('.ui-range-slider')];
        if (!from || !to) return;

        if (
            control &&
            (sliders.length !== 2 || !control.querySelector('[data-range-fill]'))
        ) return;
        const numeric = group.dataset.filterRange === 'number';
        const valueOf = (input, fallback) => input.value === '' ? fallback : input.valueAsNumber;
        const formatter = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 12 });
        const format = value => {
            if (!numeric) {
                return String(value).split('-').reverse().join('/');
            }

            const unit = group.dataset.rangeUnit;

            return formatter.format(Number(value)) + (unit ? ` ${unit}` : '');
        };

        const sync = () => {
            const reversed = from.value !== '' && to.value !== '' && from.valueAsNumber > to.valueAsNumber;
            to.setCustomValidity(reversed
                ? (numeric ? 'Giá trị tối đa phải từ mức tối thiểu trở lên.' : 'Ngày đến phải bằng hoặc sau ngày từ.')
                : '');
            if (summary) {
                summary.textContent = [
                    from.value !== '' ? 'Từ ' + format(from.value) : '',
                    to.value !== '' ? (from.value !== '' ? 'đến ' : 'Đến ') + format(to.value) : '',
                ].filter(Boolean).join(' ') || 'Không giới hạn';
            }
            if (!control) return;
            const min = Number(sliders[0].min);
            const max = Number(sliders[0].max);
            sliders[0].value = valueOf(from, min);
            sliders[1].value = valueOf(to, max);
            const positions = sliders.map(slider =>
                max > min
                    ? (slider.valueAsNumber - min) / (max - min) * 100
                    : 0
            );
            const fill = control.querySelector('[data-range-fill]');
            fill.setAttribute('x1', positions[0] + '%');
            fill.setAttribute('x2', (reversed ? positions[0] : positions[1]) + '%');
            sliders.forEach(slider => slider.setAttribute('aria-valuetext', format(slider.value)));
            control.dataset.stackedAtMax = String(positions.every(position => position === 100));
        };

        [from, to].forEach(input => input.addEventListener('input', sync));
        sliders.forEach((slider, index) => slider.addEventListener('input', () => {
            const target = index === 0 ? from : to;
            const opposite = index === 0 ? to : from;
            const value = slider.valueAsNumber;
            const bound = opposite.valueAsNumber;
            // Giữ nguyên đầu kia, kể cả khi ô nhập có độ chính xác cao hơn step.
            target.value = Number.isFinite(bound) ? (index === 0 ? Math.min(value, bound) : Math.max(value, bound)) : value;
            sync();
        }));
        sync();
        if (control) control.hidden = false;
    });

    document.addEventListener('click', async event => {
        if (event.defaultPrevented) return;
        const close = event.target.closest('[data-panel-close]');
        const panel = close?.closest('dialog[open]');
        if (panel) {
            event.preventDefault();
            if (!saving.has(panel)) panel.close();
            return;
        }
        const filter = event.target.closest('[data-filter-drawer-open]');
        if (filter) {
            const dialog = document.getElementById(filter.dataset.filterDrawerOpen);
            if (dialog && !dialog.open) open(dialog, filter);
            return;
        }
        const link = event.target.closest('a[data-form-modal-open]');

        if (
            !link ||
            event.button !== 0 ||
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey ||
            event.altKey
        ) return;

        const dialog = document.getElementById(link.dataset.formModalOpen);

        if (
            !dialog?.matches('[data-form-modal]') ||
            dialog.open ||
            link.origin !== location.origin
        ) return;

        event.preventDefault();

        // Không tải lặp khi người dùng bấm nhiều lần.
        if (requests.has(dialog)) return;

        const request = new AbortController();

        requests.set(dialog, request);
        link.setAttribute('aria-busy', 'true');

        const content = dialog.querySelector('[data-form-modal-content]');
        const isDelete = dialog.matches('[data-delete-modal]');

        try {
            // Tải biểu mẫu khi Modal vẫn đang đóng.
            const response = await fetch(link.href, {
                headers: fragmentHeader,
                signal: request.signal
            });

            if (!response.ok) {
                throw new Error('Form unavailable');
            }

            // Chuẩn bị đầy đủ nội dung trước khi mở Modal.
            const ready = await displayFragment(
                dialog,
                response,
                request.signal
            );

            if (!ready || request.signal.aborted) return;

            open(dialog, link);
            focusForm(dialog);

        } catch {
            if (!request.signal.aborted) {
                dialog.querySelector('[data-form-modal-title]').textContent =
                    link.textContent.trim();

                feedback(
                    dialog,
                    '',
                    isDelete
                        ? 'Không tải được thông tin xác nhận xóa.'
                        : 'Không tải được biểu mẫu. Bạn có thể mở trang biểu mẫu để tiếp tục.'
                );

                const fallback = document.createElement('a');
                fallback.href = link.href;
                fallback.className = isDelete ? 'ui-delete-modal__button' : 'ui-button ui-button--outline';
                fallback.textContent = isDelete ? 'Mở trang xác nhận' : 'Mở trang biểu mẫu';

                if (isDelete) {
                    const closeButton = document.createElement('button');
                    closeButton.type = 'button';
                    closeButton.className = 'ui-delete-modal__button';
                    closeButton.setAttribute('data-panel-close', '');
                    closeButton.textContent = 'Đóng';
                    const actions = document.createElement('div');
                    actions.className = 'ui-delete-modal__actions';
                    actions.append(closeButton, fallback);
                    content.replaceChildren(actions);
                } else {
                    content.replaceChildren(fallback);
                }
                if (!dialog.open) open(dialog, link);
                if (isDelete) focusForm(dialog);
            }
        } finally {
            if (requests.get(dialog) === request) {
                requests.delete(dialog);
            }

            link.removeAttribute('aria-busy');
        }
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        const dialog = form.closest('dialog[data-form-modal][open]');
        if (!dialog) return;
        event.preventDefault();
        if (saving.has(dialog)) return;
        const action = new URL(form.action);
        if (action.origin !== location.origin || form.method !== 'post') {
            feedback(dialog, '', 'Không thể gửi biểu mẫu này.');
            return;
        }
        // Gửi đúng payload của form thường, gồm CSRF và context quay lại danh sách.
        const body = new FormData(form);
        const isDelete = dialog.matches('[data-delete-modal]');
        saving.add(dialog);
        form.setAttribute('aria-busy', 'true');
        const buttons = [...dialog.querySelectorAll('button:not([disabled])')];
        buttons.forEach(button => { button.disabled = true; });
        feedback(dialog, isDelete ? 'Đang xóa…' : 'Đang lưu…');
        try {
            const response = await fetch(action, { method: 'POST', body, headers: fragmentHeader });
            if (response.status === 422 || response.status === 409) {
                if (await displayFragment(dialog, response)) {
                    focusForm(dialog);
                }
                return;
            }
            if (!response.ok || response.redirected) throw new Error('Save failed');
            const result = await response.json();
            if (typeof result.redirect !== 'string' || !result.redirect) throw new Error('Missing redirect');
            const next = new URL(result.redirect, location.href);
            if (next.origin !== location.origin) throw new Error('Unexpected redirect');
            dialog.close();
            location.assign(next.href);
        } catch {
            feedback(dialog, '', isDelete
                ? 'Không xác nhận được kết quả xóa. Hãy kiểm tra danh sách trước khi gửi lại.'
                : 'Không xác nhận được kết quả lưu. Hãy kiểm tra danh sách trước khi gửi lại.');
        } finally {
            saving.delete(dialog);
            form.removeAttribute('aria-busy');
            buttons.forEach(button => { button.disabled = false; });
        }
    });
})();

// Custom Sort Dropdown dùng chung cho CRM.
(() => {
    'use strict';

    const dropdowns = [];

    document.querySelectorAll('[data-ui-sort]').forEach(root => {
        const native = root.querySelector('[data-sort-native]');
        const select = root.querySelector('[data-sort-select]');
        const trigger = root.querySelector('[data-sort-trigger]');
        const value = root.querySelector('[data-sort-value]');
        const menu = root.querySelector('[data-sort-menu]');
        const options = [...root.querySelectorAll('[data-sort-option]')];
        const form = select?.form;

        if (
            !native ||
            !select ||
            !trigger ||
            !value ||
            !menu ||
            !options.length ||
            !form ||
            form.method !== 'get' ||
            typeof form.requestSubmit !== 'function'
        ) return;

        // Đồng bộ nhãn và tiêu chí đang được chọn.
        const sync = () => {
            value.textContent =
                select.selectedOptions[0]?.textContent.trim() || '';

            options.forEach(option => {
                const selected =
                    option.dataset.sortOption === select.value;

                option.setAttribute(
                    'aria-pressed',
                    String(selected)
                );
            });
        };

        // Đóng dropdown.
        const close = (restoreFocus = false) => {
            menu.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');

            if (restoreFocus) {
                trigger.focus({ preventScroll: true });
            }
        };

        // Mở dropdown.
        const open = () => {
            dropdowns.forEach(dropdown => dropdown.close());

            menu.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
        };

        dropdowns.push({ root, close });

        // Bật hoặc tắt dropdown.
        trigger.addEventListener('click', () => {
            if (menu.hidden) {
                open();
            } else {
                close();
            }
        });

        // Chọn tiêu chí và gửi form ngay lập tức.
        options.forEach(option => {
            option.addEventListener('click', () => {
                const nextValue = option.dataset.sortOption;

                if (select.value === nextValue) {
                    close(true);
                    return;
                }

                select.value = nextValue;

                sync();
                close(true);

                // Quay về trang đầu khi thay đổi sắp xếp.
                const page = form.querySelector(
                    'input[type="hidden"][name="page"]'
                );

                if (page) {
                    page.value = '1';
                }

                form.requestSubmit();
            });
        });

        // Hỗ trợ bàn phím.
        root.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !menu.hidden) {
                event.preventDefault();
                close(true);
                return;
            }

            if (
                event.key !== 'ArrowDown' &&
                event.key !== 'ArrowUp'
            ) return;

            event.preventDefault();

            if (menu.hidden) {
                open();

                const selected = options.find(option =>
                    option.dataset.sortOption === select.value
                );

                (selected || options[0]).focus();
                return;
            }

            const current = options.indexOf(
                document.activeElement
            );

            const direction =
                event.key === 'ArrowDown' ? 1 : -1;

            const next = current === -1
                ? (direction === 1 ? 0 : options.length - 1)
                : (current + direction + options.length)
                    % options.length;

            options[next].focus();
        });

        // Đóng dropdown khi focus chuyển ra ngoài.
        root.addEventListener('focusout', event => {
            if (!root.contains(event.relatedTarget)) {
                close();
            }
        });

        select.addEventListener('change', sync);

        // Đồng bộ khi quay lại trang bằng nút Back.
        window.addEventListener('pageshow', () => {
            sync();
            close();
        });

        // Kích hoạt Custom Sort Dropdown.
        sync();

        native.hidden = true;
        trigger.hidden = false;

    });

    // Bấm bên ngoài để đóng dropdown.
    document.addEventListener('click', event => {
        dropdowns.forEach(({ root, close }) => {
            if (!root.contains(event.target)) {
                close();
            }
        });
    });
})();

// Tự động áp dụng số dòng trên mỗi trang.
document.addEventListener('change', event => {
    const select = event.target;

    if (!select.matches('.ui-page-size [data-page-size]')) return;

    select.form?.requestSubmit();
});


/* ==================== Live Search ==================== */

document.querySelectorAll('[data-list-search]').forEach(root => {
    const form = root.querySelector('[data-list-search-form]');
    const input = form?.querySelector('[data-list-search-input]');
    const status = root.querySelector('[data-list-search-status]');
    const regions = [...root.querySelectorAll('[data-list-search-region]')];
    const rows = regions.find(region => region.dataset.listSearchRegion === 'rows');
    if (!input || !status || !rows || typeof AbortController === 'undefined' || typeof fetch !== 'function') return;

    const getQuery = () => {
        const params = new URLSearchParams(new FormData(form));
        params.set(input.name, input.value.trim());
        params.delete('page');
        params.sort();
        return params;
    };
    const contextKey = params => {
        const context = new URLSearchParams(params);
        context.delete(input.name);
        return context.toString();
    };
    const initial = getQuery();
    const context = contextKey(initial);
    const currentPage = new URL(root.dataset.listSearchUrl, location.href).searchParams.get('page');
    let applied = Number(currentPage) > 1 ? null : initial.toString();
    let composing = false;
    let timer;
    let queued;
    let pending;

    const feedback = (text = '', busy = false, error = false) => {
        if (busy) rows.setAttribute('aria-busy', 'true');
        else rows.removeAttribute('aria-busy');
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    };

    // Vô hiệu hóa response cũ ngay khi gõ hoặc chuyển sang thao tác khác.
    const cancel = () => {
        clearTimeout(timer);
        queued = null;
        const previous = pending;
        pending = null;
        previous?.controller.abort();
        feedback();
    };

    const update = html => {
        const fragment = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-list-search]');
        const href = fragment?.dataset.listSearchUrl;
        if (!href) throw new Error('Missing list fragment');
        const next = new URL(href, location.href);
        if (next.origin !== location.origin || next.pathname !== new URL(form.action).pathname
            || next.searchParams.get('route') !== initial.get('route')) throw new Error('Unexpected list URL');

        // Kiểm tra đủ các vùng trước khi cập nhật. Toolbar và input giữ nguyên node.
        const sourceRegions = new Map([...fragment.querySelectorAll('[data-list-search-region]')]
            .map(node => [node.dataset.listSearchRegion, node]));
        const sourceLinks = new Map([...fragment.querySelectorAll('[data-list-search-link]')]
            .map(node => [node.dataset.listSearchLink, node.getAttribute('href')]));
        const links = [...root.querySelectorAll('[data-list-search-link]')];
        if (regions.some(node => !sourceRegions.has(node.dataset.listSearchRegion))
            || links.some(node => !sourceLinks.get(node.dataset.listSearchLink))) throw new Error('Incomplete list fragment');

        history.replaceState(history.state, '', next.href);
        document.dispatchEvent(new Event('workspace:close-row-menu'));
        regions.forEach(node => node.replaceChildren(...sourceRegions.get(node.dataset.listSearchRegion).childNodes));
        links.forEach(link => link.setAttribute('href', sourceLinks.get(link.dataset.listSearchLink)));
        root.querySelectorAll('[data-list-search-context] input[type="hidden"]').forEach(field => {
            if (field.name === input.name) {
                field.defaultValue = next.searchParams.get(input.name) ?? '';
                field.value = field.defaultValue;
            }
        });
        root.dataset.listSearchUrl = next.href;
        root.dispatchEvent(new Event('workspace:list-updated', { bubbles: true }));
    };

    const load = async key => {
        queued = null;
        const controller = new AbortController();
        const request = { key, controller };
        pending = request;
        feedback('', true);
        const timeout = setTimeout(() => controller.abort(), 15000);

        try {
            const url = new URL(form.action);
            url.search = key;
            const response = await fetch(url, {
                headers: { 'X-Admin-List-Fragment': '1' },
                redirect: 'manual',
                signal: controller.signal,
            });
            if (pending !== request) return;
            if (response.type === 'opaqueredirect' || response.status === 401) {
                feedback('Phiên đăng nhập đã hết. Vui lòng đăng nhập lại.', false, true);
                return;
            }
            if (response.status === 403) {
                feedback('Bạn không có quyền xem danh sách này.', false, true);
                return;
            }
            if (!response.ok || response.headers.get('X-Admin-List-Fragment') !== '1') throw new Error('Invalid list response');
            const html = await response.text();
            if (pending !== request) return;
            update(html);
            applied = key;
            feedback();
        } catch {
            if (pending === request) feedback('Không tải được kết quả. Nhấn Enter để thử lại.', false, true);
        } finally {
            clearTimeout(timeout);
            if (pending === request) pending = null;
        }
    };

    const search = (immediate = false) => {
        const key = getQuery().toString();
        if (pending?.key === key || (!immediate && queued === key)) return;
        cancel();
        if (composing || key === applied) return;
        if (immediate) load(key);
        else {
            queued = key;
            timer = setTimeout(() => load(key), 350);
        }
    };

    input.addEventListener('compositionstart', () => { composing = true; cancel(); });
    input.addEventListener('compositionend', () => { composing = false; search(); });
    input.addEventListener('input', () => { if (!composing) search(); });
    input.addEventListener('search', () => { if (!composing) search(); });
    input.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || composing || event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        search(true);
    });

    root.addEventListener('submit', event => {
        // Sắp xếp, lọc và phân trang vẫn dùng GET, với ngữ cảnh đã áp dụng.
        if (event.target !== form || contextKey(getQuery()) !== context) {
            cancel();
            return;
        }
        event.preventDefault();
        if (!composing) search(true);
    });
    root.addEventListener('click', event => {
        if (event.target.closest('a[href], summary, [data-filter-drawer-open]')) cancel();
    }, true);
    root.addEventListener('focusin', event => {
        if (rows.contains(event.target) && (pending || queued)) cancel();
    });
    window.addEventListener('pagehide', cancel);
});

/* Auto Search GET cho các toolbar chưa bật Live Search. */

(() => {
    'use strict';

    document.querySelectorAll('[data-auto-search]').forEach(input => {
        const form = input.form;
        if (!form) return;

        let timer;
        let composing = false;

        const search = () => {
            clearTimeout(timer);

            if (composing) return;

            timer = setTimeout(() => {
                const page = form.querySelector('[name="page"]');

                if (page) page.value = '1';

                form.requestSubmit();
            }, 500);
        };

        input.addEventListener('input', search);

        // Hỗ trợ bộ gõ tiếng Việt và IME.
        input.addEventListener('compositionstart', () => {
            composing = true;
            clearTimeout(timer);
        });

        input.addEventListener('compositionend', () => {
            composing = false;
            search();
        });

        form.addEventListener('submit', () => {
            clearTimeout(timer);
        });
    });
})();
