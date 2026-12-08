'use strict';
(() => {
    const navigation = document.querySelector('[data-booking-navigation]');
    const cancelForm = document.querySelector('[data-booking-cancel]');
    if (navigation) {
        const pageUrl = location.href;
        const marker = 'strykeBookingNavigation';
        let leaving = false, destination = null;
        const cancelError = document.querySelector('[data-cancel-error]');
        const cancelButton = cancelForm?.querySelector('button');
        // One same-document entry intercepts ordinary Back. Refresh reuses the guard.
        function armBack() {
            if (history.state?.[marker] === pageUrl && history.state?.step === 'guard') return;
            history.replaceState({[marker]:pageUrl, step:'base'}, '', pageUrl);
            history.pushState({[marker]:pageUrl, step:'guard'}, '', pageUrl);
        }
        function goToSchedule(url) {
            destination = url;
            if (history.state?.[marker] === pageUrl && history.state?.step === 'guard') {
                // Consume our own guard only; the route from PHP determines the destination.
                history.go(-1);
                setTimeout(() => { if (destination) location.replace(destination); }, 350);
            } else location.replace(destination);
        }
        async function leave() {
            if (leaving) return;
            if (!cancelForm) { goToSchedule(navigation.dataset.backUrl); return; }
            leaving = true;
            const request = new AbortController();
            const timeout = setTimeout(() => request.abort(), 12000);
            try {
                if (cancelButton) {
                    cancelButton.disabled = true;
                    cancelButton.setAttribute('aria-busy', 'true');
                }
                if (cancelError) cancelError.hidden = true;
                const response = await fetch(cancelForm.action, {
                    method:'POST', body:new FormData(cancelForm),
                    headers:{Accept:'application/json'}, signal:request.signal
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.redirect) throw new Error(result.error || 'Chưa xác nhận được việc hủy. Vui lòng thử lại; nếu phiên đã hết hạn, tải lại trang và đăng nhập.');
                goToSchedule(result.redirect);
            } catch (error) {
                if (cancelError) {
                    cancelError.hidden = false;
                    const messageEl = cancelError.querySelector('[data-cancel-message]');
                    if (messageEl) {
                        messageEl.textContent = error.name === 'AbortError'
                            ? 'Chưa nhận được kết quả hủy. Vui lòng thử lại; yêu cầu lặp không hủy hoặc hoàn tồn hai lần.' : error.message;
                    }
                    cancelError.querySelector('button')?.focus();
                }
                armBack();
            } finally {
                clearTimeout(timeout);
                leaving = false;
                if (cancelButton) {
                    cancelButton.disabled = false;
                    cancelButton.removeAttribute('aria-busy');
                }
            }
        }
        armBack();
        window.addEventListener('popstate', event => {
            if (destination) { location.replace(destination); return; }
            if (event.state?.[marker] === pageUrl && event.state?.step === 'base') leave();
        });
        cancelForm?.addEventListener('submit', event => { event.preventDefault(); leave(); });
        document.querySelector('[data-retry-cancel]')?.addEventListener('click', leave);
        document.querySelector('[data-booking-back]')?.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault(); leave();
        });
        window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    }
    const form = document.querySelector('[data-booking-form]');
    if (form) {
        const dialog=form.querySelector('[data-service-dialog]');
        const note=form.querySelector('textarea[name=note]');
        const open=form.querySelector('[data-open-services]');
        const apply=dialog?.querySelector('[data-apply-services]');
        const list=form.querySelector('[data-selected-services]');
        const rows=()=>[...form.querySelectorAll('[data-service-row]')];
        const quantities=()=>Object.fromEntries(rows().map(row=>[row.dataset.serviceRow,Number(row.querySelector('input').value)||0]));
        let applied=quantities(), busy=false, synchronized=true, timer;
        let acceptedNote=note?.value || '';
        const confirm = () => form.querySelector('[data-confirm-booking]');

        const loginButton = () =>
            form.querySelector('button[name="action"][value="login"]');

        function updateActionButtons() {
            const confirmButton = confirm();
            const login = loginButton();

            if (confirmButton) {
                confirmButton.disabled = busy || !synchronized;
            }

            if (login) {
                login.disabled = busy;
            }
        }
        const feedback=message=>{
            for(const node of form.querySelectorAll('[data-booking-feedback], [data-service-feedback]')) {
                node.textContent=message;node.hidden=!message;
            }
        };
        function restore() {
            rows().forEach(row => {
                row.querySelector('input').value =
                    String(applied[row.dataset.serviceRow] || 0);

                updateDraftAmount(row);
            });
        }
        function serviceData(data, values) {
            for(const key of [...data.keys()]) if(/^services\[/.test(key)) data.delete(key);
            for(const [id,quantity] of Object.entries(values)) if(quantity>0) data.set('services['+id+']',String(quantity));
        }
        // Native confirmation/login submits must never include un-applied modal edits.
        form.addEventListener('formdata',event=>serviceData(event.formData,applied));
        function renderSelected() {
            if(!list)return;
            list.replaceChildren();
            const ul=document.createElement('ul');ul.className='booking-selected-list';
            rows().forEach(row=>{
                const id=row.dataset.serviceRow,quantity=applied[id]||0;
                if(!quantity)return;
                const name=row.querySelector('.booking-service-name h3').textContent.trim();
                const li=document.createElement('li'),info=document.createElement('div');
                const title = document.createElement('span');
                title.className = 'booking-selected-name';
                title.textContent = name;

                const count = document.createElement('span');
                count.className = 'booking-selected-quantity';
                count.textContent = '× ' + quantity.toLocaleString('vi-VN');
                const amount=document.createElement('span');amount.className='booking-selected-amount';amount.textContent=row.querySelector('[data-service-amount]').textContent.trim();
                const remove=document.createElement('button');remove.type='button';remove.className='booking-selected-remove';remove.dataset.removeApplied=id;
                remove.title='Xóa '+name;remove.setAttribute('aria-label','Xóa '+name);remove.disabled=busy;
                remove.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>';
                amount.append(remove);info.append(title,count);li.append(info,amount);ul.append(li);
            });
            if(ul.childElementCount)list.append(ul);
            else {const empty=document.createElement('p');empty.className='booking-empty-services';empty.textContent='Bạn chưa chọn dịch vụ nào.';list.append(empty);}
        }
        function filter() {
            if(!dialog)return;
            const keyword=dialog.querySelector('[data-service-search]').value.trim().toLocaleLowerCase('vi');
            rows().forEach(row=>row.hidden=!row.querySelector('h3').textContent.toLocaleLowerCase('vi').includes(keyword));
            dialog.querySelector('[data-service-search-empty]').hidden=rows().some(row=>!row.hidden);
        }
        function close() {
            if(busy)return;
            restore();dialog?.close();open?.focus();
            if(acceptedNote!==(note?.value||'')) review({...applied},false);
        }
        open?.addEventListener('click',()=>{
            if(busy)return;clearTimeout(timer);restore();filter();feedback('');dialog.showModal();dialog.querySelector('[data-service-search]').focus();
        });
        dialog?.querySelector('[data-close-services]').addEventListener('click',close);
        dialog?.addEventListener('cancel',event=>{event.preventDefault();close();});
        // A queued close event must not reset a dialog that has already reopened.
        dialog?.addEventListener('close',()=>{if(!busy&&!dialog.open)restore();});
        dialog?.addEventListener('click',event=>{if(event.target===dialog)close();});
        dialog?.querySelector('[data-service-search]').addEventListener('input',filter);
        function updateDraftAmount(row) {
            const input = row.querySelector('input[type="number"]');
            const amount = row.querySelector('[data-service-amount]');

            if (!input || !amount) return;

            const quantity = Number(input.value) || 0;
            const unitPriceCents = Number(row.dataset.unitPriceCents);

            if (!Number.isFinite(unitPriceCents)) return;

            const totalCents = quantity * unitPriceCents;

            amount.textContent = quantity > 0
                ? new Intl.NumberFormat('vi-VN').format(totalCents / 100) + ' đ'
                : '—';
        }
        function normalize(input) {
            const value=Number(input.value);
            input.value=String(Number.isFinite(value)?Math.max(0,Math.min(Number(input.max),Math.trunc(value))):0);
        }
        form.addEventListener('click',event=>{
            const button=event.target.closest('[data-quantity], [data-remove-service], [data-remove-applied]');
            if(!button||button.disabled||busy)return;
            if(button.hasAttribute('data-remove-applied')) {
                const candidate={...applied,[button.dataset.removeApplied]:0};review(candidate,false);return;
            }
            const row = button.closest('[data-service-row]');
            const input = row.querySelector('input');

            input.value = button.hasAttribute('data-remove-service')
                ? '0'
                : String(Number(input.value || 0) + Number(button.dataset.quantity));

            normalize(input);
            updateDraftAmount(row);
                    });
        dialog?.addEventListener('input', event => {
            if (!event.target.matches('input[type="number"]')) return;

            normalize(event.target);
            updateDraftAmount(event.target.closest('[data-service-row]'));
        });
        apply?.addEventListener('click',()=>{
            if(busy)return;
            rows().forEach(row=>normalize(row.querySelector('input')));
            const candidate=quantities();
            if(synchronized&&acceptedNote===(note?.value||'')&&JSON.stringify(candidate)===JSON.stringify(applied)){close();return;}
            review(candidate,true);
        });
        async function review(candidate,closeAfter) {
            if(busy)return;
            clearTimeout(timer);busy=true;synchronized=false;
            const controls=[...form.querySelectorAll('button,input[type=number],textarea')].map(node=>[node,node.disabled]);
            controls.forEach(([node])=>node.disabled=true);
            form.setAttribute('aria-busy','true');feedback('');
            const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
            const sentNote=note?.value||'';
            try {
                const body=new FormData(form);serviceData(body,candidate);body.set('note',sentNote);
                const response=await fetch(form.getAttribute('action'),{method:'POST',body,signal:controller.signal});
                const page=new DOMParser().parseFromString(await response.text(),'text/html');
                const summary=page.querySelector('.booking-summary'),quote=page.querySelector('[name=quote]'),lines=page.querySelector('.booking-schedule-list'),services=page.querySelector('.booking-dialog-list');
                if(!response.ok||!summary||!quote||!lines||!!dialog!==!!services)throw new Error(page.querySelector('.booking-error')?.textContent||'Không thể cập nhật báo giá (HTTP '+response.status+'). Vui lòng thử lại hoặc tải lại trang.');
                // Quantity changes are intentional; compare unit rates and court lines instead of the total/fingerprint.
                const courtChanged = lines.dataset.courtQuote !== form.querySelector('.booking-schedule-list').dataset.courtQuote;
                const serviceChanged = services && rows().some(row => {
                    const id=row.dataset.serviceRow;
                    if(!(candidate[id]>0))return false;
                    const updated=[...services.querySelectorAll('[data-service-row]')].find(item=>item.dataset.serviceRow===id);
                    return updated && updated.dataset.unitPriceCents!==row.dataset.unitPriceCents;
                });
                form.querySelector('.booking-summary').replaceWith(summary);
                form.querySelector('.booking-schedule-list').replaceWith(lines);
                if(services)dialog.querySelector('.booking-dialog-list').replaceChildren(...services.childNodes);
                form.elements.quote.value=quote.value;
                applied=quantities();acceptedNote=sentNote;synchronized=true;
                renderSelected();filter();
                if(closeAfter)dialog.close();
                feedback(courtChanged || serviceChanged
                    ? 'Giá hoặc thông tin sân/dịch vụ đã thay đổi. Vui lòng kiểm tra lại báo giá trước khi xác nhận.' : '');
            } catch(error) {
                // A failed/lost response may already have changed the server draft.
                // Keep the last accepted display but require a successful review before confirm.
                if(!closeAfter)restore();
                feedback(error.name==='AbortError'?'Máy chủ phản hồi quá lâu. Chưa áp dụng thay đổi; vui lòng thử lại.':error.message);
            } finally {
                clearTimeout(timeout);busy=false;form.removeAttribute('aria-busy');
                controls.forEach(([node, disabled]) => {
                    if (node.isConnected) {
                        node.disabled = disabled;
                    }
                });

                form.querySelectorAll('[data-remove-applied]').forEach(node => {
                    node.disabled = false;
                });

                updateActionButtons();
            }
        }
        note?.addEventListener('input', () => {
            if (busy) return;

            clearTimeout(timer);

            synchronized = false;
            updateActionButtons();

            timer = setTimeout(() => {
                review({...applied}, false);
            }, 300);
        });
        form.addEventListener('submit', event => {
        if (busy || dialog?.open) {
            event.preventDefault();
            return;
        }

        const submitter = event.submitter;

        const isConfirm = submitter?.hasAttribute('data-confirm-booking');
        const isLogin = submitter?.matches(
            'button[name="action"][value="login"]'
        );

        // Xác nhận thanh toán chỉ khi báo giá đã đồng bộ
        if (isConfirm && !synchronized) {
            event.preventDefault();
            review({...applied}, false);
            return;
        }

        // Giữ nguyên dữ liệu dịch vụ đã áp dụng
        restore();

        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }

        clearTimeout(timer);

        // Khóa các nút sau khi form được gửi.
        // Dùng setTimeout để trình duyệt kịp ghi nhận submitter,
        // đặc biệt là name/value của nút đăng nhập.
        setTimeout(() => {
            form.querySelectorAll(
                'button[type="submit"], button[name="action"], [data-confirm-booking]'
            ).forEach(button => {
                button.disabled = true;
            });
        }, 0);
    });
        renderSelected();
        updateActionButtons();
    }
    const waiting=document.querySelector('[data-booking-wait]');
    if (!waiting || waiting.dataset.pollingInitialized === '1') return;
    waiting.dataset.pollingInitialized = '1';
    let epoch=Date.parse(waiting.dataset.now), start=performance.now(), state=waiting.dataset.state;
    const parseDeadline = value => value ? Date.parse(value.replace(' ', 'T') + '+07:00') : NaN;
    let deadline = parseDeadline(waiting.dataset.expires);
    const counter=waiting.querySelector('[data-countdown]'), message=waiting.querySelector('[data-wait-message]');
    const statusError = waiting.querySelector('[data-payment-status-error]');
    const labels = {CHO_THANH_TOAN:'Sân đang được tạm giữ', DA_HUY:'Đã hủy giữ sân', HET_HAN:'Đã hết thời gian giữ sân', DA_XAC_NHAN:'Booking đã được xác nhận', HOAN_THANH:'Booking đã hoàn thành', CHO_XAC_NHAN:'Đang chờ nhân viên xác nhận'};
    const paymentStates = ['CHO_THANH_TOAN', 'THANH_CONG', 'HET_HAN', 'HUY', 'CAN_DOI_SOAT'];
    const pollInterval = 5000, requestTimeout = 12000;
    let request = null, pollTimer = null, tickTimer = null;
    let suspended = false, expirySent = false, checkedAtDeadline = false, retryAfter = 0;

    function isTerminal() {
        return state === 'DA_HUY' || state === 'HET_HAN'
            || (['DA_XAC_NHAN', 'HOAN_THANH'].includes(state) && waiting.dataset.paymentStatus === 'THANH_CONG');
    }

    function stopAllTimers() {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        if (tickTimer !== null) {
            clearInterval(tickTimer);
            tickTimer = null;
        }
    }

    function secondsRemaining() {
        return Number.isFinite(deadline)
            ? Math.max(0, Math.ceil((deadline - epoch - (performance.now() - start)) / 1000))
            : 0;
    }

    async function refresh() {
        if (request || suspended || isTerminal() || performance.now() < retryAfter) return;

        const controller = new AbortController();
        const {signal} = controller;
        request = controller;
        const timeout = setTimeout(() => controller.abort(), requestTimeout);
        try {
            // Preserve the existing expiry trigger. The complete status snapshot drives the UI.
            if (waiting.dataset.expireUrl && !expirySent && state === 'CHO_THANH_TOAN'
                && Number.isFinite(deadline) && secondsRemaining() === 0
                && waiting.dataset.receiptSubmitted !== '1'
                && !['THANH_CONG', 'CAN_DOI_SOAT'].includes(waiting.dataset.paymentStatus)) {
                expirySent = true;
                const body = new FormData();
                body.append('id', waiting.dataset.bookingId || '');
                body.append('_token', document.querySelector('input[name="_token"]')?.value || '');
                const expiry = await fetch(waiting.dataset.expireUrl, {
                    method: 'POST', body, headers: {Accept: 'application/json'}, signal
                });
                if (!expiry.ok) throw new Error('Expiry request failed');
                await expiry.json();
            }
            if (signal.aborted || suspended) return;

            const response = await fetch(waiting.dataset.statusUrl, {headers: {Accept: 'application/json'}, cache: 'no-store', signal});
            if (!response.ok) throw new Error('Status request failed');
            const data = await response.json();
            if (signal.aborted || suspended) return;

            const serverNow = Date.parse(data?.now);
            const serverDeadline = parseDeadline(typeof data?.expires === 'string' ? data.expires : '');
            if (!Object.hasOwn(labels, data?.state) || !Number.isFinite(serverNow)
                || (data.expires !== null && !Number.isFinite(serverDeadline))
                || typeof data.receipt_submitted !== 'boolean'
                || (!paymentStates.includes(data.payment_status)
                    && !(data.payment_status === null && !waiting.dataset.paymentStatus))) {
                throw new Error('Invalid payment status snapshot');
            }

            const sampledAt = performance.now();
            const estimatedNow = Number.isFinite(epoch) ? epoch + (sampledAt - start) : serverNow;
            epoch = Math.max(serverNow, estimatedNow);
            start = sampledAt;
            deadline = serverDeadline;
            state = data.state;
            waiting.dataset.receiptSubmitted = data.receipt_submitted ? '1' : '0';
            waiting.dataset.paymentStatus = data.payment_status ?? '';
            const reasonEl = waiting.querySelector('[data-reconcile-reason]');
            if (reasonEl && typeof data.payment_note === 'string' && data.payment_note.trim() !== '') {
                reasonEl.textContent = data.payment_note;
            }
            retryAfter = 0;
            if (statusError) statusError.hidden = true;
            tick();
        } catch {
            if (!suspended && !isTerminal()) {
                retryAfter = performance.now() + pollInterval;
                if (statusError) statusError.hidden = false;
            }
        } finally {
            clearTimeout(timeout);
            request = null;
        }
    }

    function tick() {
        const paymentStatus = waiting.dataset.paymentStatus;
        const isReconcile = (paymentStatus === 'CAN_DOI_SOAT');
        const hasReceipt = (waiting.dataset.receiptSubmitted === '1');

        const seconds = secondsRemaining();

        const isConfirmed = (state==='DA_XAC_NHAN' || state==='HOAN_THANH') && paymentStatus==='THANH_CONG' && !isReconcile;
        // Evidence does not extend the original hold or prove that money was received.
        const isReceiptWaiting = hasReceipt && !isReconcile
            && (state==='CHO_XAC_NHAN' || (state==='CHO_THANH_TOAN' && seconds>0))
            && ['CHO_THANH_TOAN','CHO_XAC_NHAN'].includes(paymentStatus);
        const isEnded = (!isConfirmed && !isReconcile && (state==='DA_HUY' || state==='HET_HAN'));
        const isWaiting = (state==='CHO_THANH_TOAN' && paymentStatus==='CHO_THANH_TOAN' && seconds>0 && !hasReceipt && !isReconcile);

        // Navigation follows persisted server status; the destination checks it again.
        const showResult = isConfirmed || isReceiptWaiting;
        if (waiting.dataset.resultPage === '1' && !showResult && waiting.dataset.waitUrl) {
            suspended = true;
            stopAllTimers();
            window.location.replace(waiting.dataset.waitUrl);
            return;
        }
        if (waiting.dataset.resultPage !== '1' && showResult && waiting.dataset.resultUrl) {
            suspended = true;
            stopAllTimers();
            window.location.replace(waiting.dataset.resultUrl);
            return;
        }

        if (counter) {
            counter.textContent = isWaiting
                ? String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0')
                : '00:00';
        }

        if (message) {
            if (isReconcile) {
                message.textContent='Giao dịch cần đối soát với chủ sân qua Zalo';
            } else if (isConfirmed) {
                message.textContent=labels[state] || 'Booking đã được xác nhận';
            } else if (isReceiptWaiting) {
                message.textContent='Đã gửi minh chứng – Chờ xác nhận thanh toán';
            } else if (isEnded) {
                message.textContent=labels[state] || 'Đã hết thời gian giữ sân';
            } else if (seconds===0) {
                message.textContent='Đang xác minh trạng thái giữ sân…';
            } else {
                message.textContent=waiting.dataset.checkoutLight === '1'
                    ? 'Thời gian giữ sân còn lại' : (labels[state] || 'Sân đang được tạm giữ');
            }
        }

        // Cập nhật hiển thị giao diện: ẩn/hiện pending, success, receipt-waiting, reconcile, expired
        const eyebrowEl=waiting.querySelector('[data-booking-eyebrow]');
        const titleEl=waiting.querySelector('[data-booking-title]');
        const toastError=waiting.querySelector('.stryke-toast-error');

        if (isReconcile) {
            if (eyebrowEl) eyebrowEl.textContent = 'CẦN ĐỐI SOÁT';
            if (titleEl) titleEl.textContent = 'Giao dịch cần đối soát thanh toán';
            document.title = 'Cần đối soát thanh toán — STRYKE';
            if (toastError) {
                toastError.hidden = true;
            }
        } else if (isConfirmed) {
            if (eyebrowEl) eyebrowEl.textContent = 'THÀNH CÔNG';
            if (titleEl) titleEl.textContent = 'Đặt sân & Thanh toán thành công';
            document.title = 'Đặt sân & Thanh toán thành công — STRYKE';
            if (toastError) {
                toastError.hidden = true;
            }
        } else if (isReceiptWaiting) {
            if (eyebrowEl) eyebrowEl.textContent = 'THANH TOÁN';
            if (titleEl) titleEl.textContent = 'Chờ xác nhận thanh toán';
            document.title = 'Chờ xác nhận thanh toán — STRYKE';
        } else if (isEnded) {
            if (eyebrowEl) eyebrowEl.textContent = 'ĐẶT SÂN';
            if (titleEl) titleEl.textContent = 'Đã hết thời gian giữ sân';
            document.title = 'Đã hết thời gian giữ sân — STRYKE';
        }

        const pendingEls=waiting.querySelectorAll('[data-payment-pending]');
        pendingEls.forEach(el => { el.hidden = !isWaiting; });

        const bottomBar=waiting.querySelector('.stryke-bottom-bar') || document.querySelector('.stryke-bottom-bar');
        if (bottomBar) bottomBar.hidden = !isWaiting;

        const result = waiting.querySelector('[data-payment-result]');

        if (result) {
            result.hidden = !(isConfirmed || isReceiptWaiting);

            const resultTitle = result.querySelector('[data-result-title]');
            const resultDescription = result.querySelector('[data-result-description]');

            if (resultTitle) {
                resultTitle.textContent = isConfirmed ? 'Thanh toán thành công!' : 'Gửi minh chứng thành công!';
            }

            if (resultDescription) {
                resultDescription.textContent = isConfirmed
                    ? 'Giao dịch và lịch đặt sân đã được xác nhận. Cảm ơn bạn đã đặt sân tại STRYKE!'
                    : 'Đã tiếp nhận ảnh biên lai của bạn và đang chờ nhân viên xác minh. Thanh toán chưa được xác nhận.';
            }
        }
        const reconcileEl=waiting.querySelector('[data-payment-reconcile]');
        if (reconcileEl) reconcileEl.hidden = !isReconcile;
        const countdownBanner=waiting.querySelector('.stryke-countdown-banner');
        if (countdownBanner) countdownBanner.hidden = state!=='CHO_THANH_TOAN' || isReconcile || paymentStatus==='THANH_CONG';
        const expiredEl = waiting.querySelector('[data-payment-expired]');

        if (expiredEl) {
            if (isReconcile || isConfirmed || isReceiptWaiting) {
                expiredEl.hidden = true;
                expiredEl.style.display = 'none';
            } else {
                expiredEl.hidden = !isEnded;
                expiredEl.style.display = expiredEl.hidden ? 'none' : '';
            }
        }

        if (cancelButtonForState()) {
            cancelButtonForState().setAttribute('aria-label', isWaiting ? 'Hủy giữ sân và về lịch sân' : 'Về lịch sân');
            if (isConfirmed) {
                cancelButtonForState().disabled = true;
            }
        }

        if (isTerminal()) {
            stopAllTimers();
            return;
        }
        const showCountdown = state === 'CHO_THANH_TOAN' && !hasReceipt && !isReconcile && paymentStatus !== 'THANH_CONG';
        if (showCountdown && seconds > 0) {
            checkedAtDeadline = false;
            if (tickTimer === null) tickTimer = setInterval(tick, 1000);
        } else {
            if (tickTimer !== null) {
                clearInterval(tickTimer);
                tickTimer = null;
            }
            if (showCountdown && !checkedAtDeadline) {
                checkedAtDeadline = true;
                refresh();
            }
        }
    }

    function cancelButtonForState() { return cancelForm?.querySelector('button'); }

    function startPolling() {
        if (!isTerminal() && pollTimer === null) pollTimer = setInterval(refresh, pollInterval);
        tick();
    }

    startPolling();
    document.addEventListener('visibilitychange',()=>{
        if (!document.hidden) refresh();
    });
    window.addEventListener('online', refresh);
    window.addEventListener('pagehide', () => {
        suspended = true;
        stopAllTimers();
        request?.abort();
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted || !suspended) return;
        suspended = false;
        startPolling();
        refresh();
    });
})();


