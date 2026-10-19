/**
 * 견적 상세 (담당자). 관리센터(admin.html) 안에서 열리며, 관리센터 로그인이 있어야 동작합니다.
 * 업체 회신을 고르면 고객 가격(업체 가격 + 부가세 + 마진, 만 원 단위 올림)과 차량 문구가 채워지고,
 * [고객에게 보내기] 한 번으로 고객에게 메일이 갑니다. 고객·업체가 메일·카톡으로 답한 내용도 여기서 기록합니다.
 */
(function () {
    'use strict';

    const STATUS = { requested: '견적 준비 중', quoted: '견적 발송', accepted: '고객 수락', booked: '예약 확정', closed: '종료' };
    const SYSTEM = { accepted: '✅ 고객이 견적을 수락했습니다', declined: '🙅 고객이 요청을 종료했습니다', booked: '📌 예약 확정', closed: '🗂 종료', reopened: '↩️ 다시 열림' };
    const VEHICLE_TYPES = [['sedan', '기사 포함 세단'], ['van7', '7인승 미니밴'], ['van9', '9인승 프리미엄 밴'], ['mini15', '15인승 미니버스'], ['prem20', '20인승 프리미엄 버스'], ['mini25', '25인승 미니버스'], ['limo28', '28인승 우등·리무진 버스'], ['bus45', '44·45인승 대형버스']];
    const CLOSE_REASONS = ['운행 완료', '고객 취소', '고객이 다른 곳으로 결정', '가격 문제', '고객 연락 두절', '배차 불가', '중복 문의', '기타'];
    const MAIL_NOTICE = {
        failed: '⚠️ 고객 메일 발송에 실패했습니다. [고객 링크 복사]로 링크를 직접 전달해 주세요.',
        off: '⚠️ 메일이 설정되지 않아 고객에게 메일이 가지 않았습니다. [고객 링크 복사]로 링크를 직접 전달해 주세요.'
    };
    const FIELD_LABELS = { price: '고객 가격', vehicle: '차량 문구', valid_until: '유효기간(오늘 이후)', company: '업체명', vehicle_type: '차종', vehicle_count: '대수', total_price: '총액', text: '내용', email: '업체 메일', vehicles: '차량번호', driver_name: '기사 이름', driver_phone: '기사 연락처' };
    const ERRORS = {
        'Not in quoted status': '이미 상태가 바뀌었습니다 (다른 창에서 처리됐을 수 있음). 화면을 새로 불러왔습니다.',
        'Status changed': '이미 상태가 바뀌었습니다 (다른 창에서 처리됐을 수 있음). 화면을 새로 불러왔습니다.',
        'Trip date passed': '이용일이 이미 지나서 업체에 요청할 수 없습니다.',
        'No offer to book': '보낸 견적이 없어서 예약 확정할 수 없습니다.',
        'Not booked': '고객 수락 또는 예약 확정 상태에서만 할 수 있습니다. 화면을 새로 불러왔습니다.'
    };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const won = n => '₩' + Number(n).toLocaleString('ko-KR');
    const today = () => new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 10); // 한국 날짜
    const addDays = days => new Date(Date.now() + 9 * 3600000 + days * 86400000).toISOString().slice(0, 10);

    /** "1,250,000" / "125만" / "1억 2천만" → 원 (서버 parse_krw 와 같은 규칙) */
    function parseKrw(value) {
        const str = String(value).replace(/[,\s원₩]|krw/gi, '');
        if (!str) return NaN;
        if (/^\d+$/.test(str)) return Number(str);
        const m = str.match(/^(?:(\d+(?:\.\d+)?)억)?(?:(\d+(?:\.\d+)?)천)?(?:(\d+(?:\.\d+)?)백)?(?:(\d+(?:\.\d+)?)?(만))?(?:(\d+)천)?(\d+)?$/);
        if (!m) return NaN;
        const n = i => Number(m[i] || 0);
        const man = m[5] ? n(2) * 1000 + n(3) * 100 + n(4) : 0;
        const won = m[5] ? n(6) * 1000 + n(7) : n(2) * 1000 + n(3) * 100 + n(6) * 1000 + n(7);
        const total = Math.round(n(1) * 1e8 + man * 1e4 + won);
        return total > 0 ? total : NaN;
    }

    const MAIL_NOTICE_OPERATOR = {
        failed: '⚠️ 업체 확정 메일 발송에 실패했습니다. 전화·카톡으로 확정 연락해 주세요.',
        off: '⚠️ 메일이 설정되지 않아 업체에 메일이 가지 않았습니다. 전화·카톡으로 확정 연락해 주세요.'
    };

    /** 업체 확정 메일 · 배차 정보 (고객 수락·예약 확정 단계) */
    function dispatchCard(d) {
        const x = d.dispatch;
        const sent = d.operator_confirms || [];
        const op = d.last_offer && d.last_offer.operator;
        return `
            <div class="quote-form qf qa-card-dispatch">
                <p class="qv-section-title">업체 확정 · 배차</p>
                ${op ? `<p class="qv-small qa-sent">고객 견적에 고른 업체: <strong>${esc(op)}</strong> ${esc(d.last_offer.operator_price)}</p>` : '<p class="qv-small qa-sent">고객 견적에 고른 업체가 없습니다 (직접 금액으로 보낸 견적). 확정할 업체 메일을 적어주세요.</p>'}
                <form class="qa-inline" data-confirm>
                    <label class="qv-label" for="qa-confirm-${esc(d.ref)}">업체에 확정 메일 보내기 (운행 내용 · 고객 이름·전화 · 배차 정보 요청 · 업체 페이지 링크)</label>
                    <div class="qa-inline-row">
                        <input type="email" id="qa-confirm-${esc(d.ref)}" name="email" value="${esc(d.confirm_email || '')}" placeholder="업체 메일" required>
                        <button type="submit" class="qa-btn qa-btn-primary">${sent.length ? '다시 보내기' : '확정 메일 보내기'}</button>
                    </div>
                </form>
                ${sent.length ? `<p class="qv-small qa-sent">확정 메일: ${sent.map(r => `${esc(r.email)} (${esc(r.at.slice(5))}${r.status !== 'sent' ? ' · 메일 미발송' : ''})`).join(', ')}</p>` : ''}
                ${x ? `
                <p class="qv-label">🚌 배차 정보 <span class="qv-small">${esc(x.at)} · ${x.via === 'staff' ? '담당자 기록' : '업체 제출'}</span></p>
                <dl class="qv-dl">
                    <dt>차량</dt><dd>${esc(x.vehicles)}</dd>
                    <dt>기사</dt><dd>${esc(x.driver_name)} · ${esc(x.driver_phone)}</dd>
                    ${x.notes ? `<dt>메모</dt><dd>${esc(x.notes)}</dd>` : ''}
                </dl>` : '<p class="qv-small qa-sent">배차 정보(차량번호·기사)가 아직 없습니다. 업체가 업체 페이지에서 보내거나, 메일·카톡으로 받으면 아래에 기록하세요.</p>'}
                <details class="qv-toggle">
                    <summary>${x ? '배차 정보 수정' : '업체가 메일·카톡으로 준 배차 정보 기록'}</summary>
                    <form class="qa-manual" data-dispatch>
                        <div class="form-group"><label class="is-required">차량번호</label><input type="text" name="vehicles" maxlength="300" required value="${esc(x ? x.vehicles : '')}" placeholder="여러 대면 쉼표로"></div>
                        <div class="form-row">
                            <div class="form-group"><label class="is-required">기사 이름</label><input type="text" name="driver_name" maxlength="100" required value="${esc(x ? x.driver_name : '')}"></div>
                            <div class="form-group"><label class="is-required">기사 연락처</label><input type="text" name="driver_phone" maxlength="100" required value="${esc(x ? x.driver_phone : '')}"></div>
                        </div>
                        <div class="form-group"><label data-optional="선택">메모</label><input type="text" name="notes" maxlength="1000" value="${esc(x && x.notes ? x.notes : '')}"></div>
                        <button type="submit" class="qa-btn qa-btn-primary">배차 정보 저장</button>
                    </form>
                </details>
            </div>`;
    }

    /** 실패 이유를 담당자가 알아들을 말로 */
    function errorText(err) {
        if (err.status === 429) return '요청이 너무 많아 잠시 막혔습니다. 몇 분 뒤 다시 시도해 주세요.';
        if (err.status === 401) return '로그인이 만료됐습니다. 관리센터에 다시 로그인해 주세요.';
        if (err.status === 403 && err.message === 'Forbidden') return err.data && err.data.permission === 'quote.view_all'
            ? '내게 배정된 견적만 볼 수 있습니다. 담당자 배정을 요청하세요.'
            : '이 작업을 할 권한이 없습니다. 최고관리자에게 역할을 요청하세요.';
        if (err.status === 422) {
            const fields = (err.data && (err.data.fields || err.data.invalid)) || [];
            return '입력을 확인해 주세요' + (fields.length ? ': ' + fields.map(f => FIELD_LABELS[f] || f).join(', ') : '');
        }
        if (err.message === 'Refund failed') return '토스페이먼츠가 환불을 거절했습니다' + (err.data && err.data.detail ? ': ' + err.data.detail : '') + '. 토스 상점관리자에서 확인해 주세요.';
        if (err.message === 'Payment not found') return '이미 환불됐거나 찾을 수 없는 결제입니다. 새로고침해 주세요.';
        if (ERRORS[err.message]) return ERRORS[err.message];
        if (err.status) return `처리하지 못했습니다 (${err.status}). 다시 시도해 주세요.`;
        return '서버에 연결하지 못했습니다. 인터넷 연결을 확인해 주세요.';
    }

    const PAY_KIND = { deposit: '예약금', full: '전액', balance: '잔금' };
    const PAY_STATUS = { paid: '결제 완료', processing: '결제사 확인 중', partial_refunded: '부분 환불', refunded: '환불 완료', failed: '실패·취소' };

    /** 결제 현황 + 건별 환불 (결제가 꺼져 있고 내역도 없으면 표시 안 함) */
    function paymentHtml(d) {
        const list = d.payments || [];
        const st = d.payment_status || {};
        if (!list.length) return d.payment_enabled && d.last_offer ? '<p class="qv-small qa-last">💳 온라인 결제: 아직 없음 (고객 페이지·견적 메일에 결제 버튼이 있습니다)</p>' : '';
        const rows = list.map(p => {
            const left = p.amount - (p.refunded || 0);
            const canRefund = (p.status === 'paid' || p.status === 'partial_refunded') && left > 0;
            return `<li class="${p.status === 'failed' ? 'qa-pay-failed' : ''}">
                <span><strong>${won(p.amount)}</strong> ${esc(PAY_KIND[p.kind] || '')} · ${esc(PAY_STATUS[p.status] || p.status)}${p.refunded ? ` (${won(p.refunded)} 환불)` : ''}</span>
                <span class="qv-small">${esc([p.method, p.card, p.approved_at || p.created_at, p.status === 'failed' ? p.error : ''].filter(Boolean).join(' · '))}${p.receipt_url ? ` · <a href="${esc(p.receipt_url)}" target="_blank" rel="noopener">영수증</a>` : ''}</span>
                ${canRefund ? `<form class="qa-refund" data-refund="${esc(p.order_id)}">
                    <input type="text" name="amount" inputmode="numeric" placeholder="환불액 (비우면 ${won(left)} 전액)">
                    <input type="text" name="reason" maxlength="200" required placeholder="사유 (예: 배차 불가, 고객 취소)">
                    <button type="submit" class="qa-btn qa-btn-danger">환불</button>
                </form>` : ''}
            </li>`;
        }).join('');
        return `<div class="qa-pay">
            <p class="qv-section-title">💳 결제 <span class="qv-small">받은 금액 ${won(st.paid || 0)} / 견적 ${won(st.price || 0)}${st.due ? ` · 남은 금액 ${won(st.due)}` : st.paid ? ' · 전액 결제' : ''}</span></p>
            <ul>${rows}</ul>
        </div>`;
    }

    /** 표준가 예약 요청이고 아직 결정 전인지 */
    const isInstantPending = d => !!(d.last_offer && d.last_offer.instant && ['quoted', 'accepted'].includes(d.status));

    /** 표준가 예약: 담당자는 수락 / 거절만 (거절하면 결제 전액 자동 환불) */
    function decideHtml(d) {
        if (!isInstantPending(d)) return '';
        const paid = d.payment_status && d.payment_status.paid > 0;
        return `<div class="qa-decide">
            <p class="qa-decide-title">⚡ 표준가 예약 요청 · ${esc(d.last_offer.price)} · ${paid ? '<strong class="qa-ok">결제 완료</strong>' : '<span class="qa-warn">결제 대기</span>'}</p>
            <div class="qa-decide-btns">
                <button type="button" class="qa-btn qa-btn-primary" data-decide="accept">수락 · 예약 확정</button>
                <select class="qa-select" data-reject-reason aria-label="거절 사유">${['배차 불가', '해당 일정 운행 불가', '요청 내용 확인 필요', '기타'].map(r => `<option>${r}</option>`).join('')}</select>
                <button type="button" class="qa-btn qa-btn-danger" data-decide="reject">거절${paid ? ' · 전액 환불' : ''}</button>
            </div>
            <button type="button" class="qf-link qa-tools-toggle" data-tools>업체 요청·직접 견적 도구 ${'보기'}</button>
        </div>`;
    }

    /** 다음에 할 일 (상세 맨 위) */
    function nextAction(d) {
        if (isInstantPending(d)) {
            return d.payment_status && d.payment_status.paid
                ? ['⚡', '표준가 예약 · 결제 완료. 업체 배차를 확인한 뒤 [수락]을 누르면 고객에게 확정 메일이 갑니다. 배차가 안 되면 [거절] (전액 자동 환불).']
                : ['⏳', '표준가 예약 요청 · 고객 결제 대기 중입니다. 결제되면 Slack 알림이 옵니다.'];
        }
        const ops = d.operators.length;
        const sent = (d.operator_requests || []).length;
        const lastMsg = d.messages[d.messages.length - 1];
        const waitingCustomer = lastMsg && lastMsg.from === 'customer';
        switch (d.status) {
            case 'closed': return waitingCustomer
                ? ['💬', '종료된 건에 고객이 메시지를 보냈습니다. 필요하면 [다시 열기] 후 답장하세요.']
                : ['🗂', '종료된 건입니다. 다시 진행하려면 [다시 열기]를 누르세요.'];
            case 'booked': return d.dispatch
                ? ['📌', '예약 확정 · 배차 정보 받음. 출발 7일 전에 최종 정보 확인, 1일 전에 고객에게 기사·차량 안내를 보내세요 (docs/출발전_안내_템플릿.md).']
                : ['🚌', '예약 확정. 업체에 확정 메일을 보내고, 출발 전날까지 배차 정보(차량번호·기사)를 받으세요 (아래 "업체 확정 · 배차").'];
            case 'accepted': return d.payment_status && d.payment_status.paid
                ? ['💳', '고객이 카드로 결제했습니다. 업체에 배차 확정 후 [예약 확정]을 누르세요. 배차가 안 되면 아래 결제 내역에서 환불하세요.']
                : ['✅', '고객이 수락했습니다. 업체에 확정 연락 후 [예약 확정]을 누르세요.'];
            case 'quoted':
                if (waitingCustomer) return ['💬', '고객 메시지에 답장이 필요합니다.'];
                if (d.last_offer && d.last_offer.expired) return ['⏰', '보낸 견적이 만료됐습니다. 고객에게 확인하거나 새 견적을 보내세요.'];
                return ['⏳', '고객 응답을 기다리는 중입니다. 고객이 메일로 수락하면 [고객이 메일로 수락함]을 누르세요.'];
            default:
                if (waitingCustomer) return ['💬', '고객 메시지에 답장이 필요합니다.'];
                if (ops) return ['📝', `업체 회신 ${ops}건 → 아래 "고객 견적"에서 업체를 고르고 보내세요.`];
                if (sent) return ['⏳', `업체 ${sent}곳에 요청했습니다. 회신을 기다리는 중 (메일·카톡으로 오면 [직접 입력]).`];
                return ['📨', '먼저 업체에 견적을 요청하세요 (아래 "업체 견적 받기").'];
        }
    }

    // 권한이 없는 동작은 화면에서 뺌 (서버도 같은 권한으로 막음, quote-thread.php ADMIN_ACTION_PERMS)
    const PERM_UI = [
        ['offer.send', '[data-offer]'],
        ['quote.status', '.qa-status, .qa-decide-btns'],
        ['payment.refund', '[data-refund]'],
        ['quote.handle', '[data-reply], .qa-log, .qa-card-ops, [data-confirm], [data-dispatch], [data-note]']
    ];
    function applyPerms(root, perms) {
        if (perms.includes('*')) return;
        PERM_UI.forEach(([perm, sel]) => {
            if (!perms.includes(perm)) root.querySelectorAll(sel).forEach(el => el.remove());
        });
    }

    /**
     * 견적 1건의 상세를 root 안에 그림. 반환값의 destroy() 로 이벤트를 정리합니다.
     */
    function mount(root, ref, token, options) {
        const opts = options || {};
        let notice = '';
        let dirty = false; // 입력 중이면 자동 새로고침으로 내용을 지우지 않음

        async function api(method, body) {
            const url = 'quote-thread.php' + (method === 'GET' ? `?role=admin&ref=${encodeURIComponent(ref)}&t=${encodeURIComponent(token)}` : '');
            const res = await fetch(url, method === 'GET' ? { credentials: 'same-origin' } : {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.assign({ role: 'admin', ref, t: token }, body))
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) throw Object.assign(new Error(data.error || res.status), { status: res.status, data });
            return data;
        }

        // 두 번 눌러 확인 (더블클릭 한 번으로는 실행 안 되게 0.4초 간격, 4초 지나면 원래대로)
        function confirmClick(btn, label, run) {
            btn.addEventListener('click', async () => {
                const armedAt = Number(btn.dataset.armedAt || 0);
                if (!armedAt || Date.now() - armedAt > 4000) {
                    btn.dataset.armedAt = String(Date.now());
                    btn.textContent = '한 번 더 누르면 ' + label;
                    setTimeout(() => {
                        if (btn.isConnected && btn.dataset.armedAt && Date.now() - Number(btn.dataset.armedAt) >= 4000) {
                            delete btn.dataset.armedAt;
                            btn.textContent = label;
                        }
                    }, 4100);
                    return;
                }
                if (Date.now() - armedAt < 400) return;
                btn.disabled = true;
                try {
                    await run();
                } catch (err) {
                    notice = '⚠️ ' + errorText(err);
                    load(true);
                }
            });
        }

        function render(d) {
            const c = d.customer;
            const todayStr = today();
            // 기본 선택: 유효기간이 남은 업체 중 가장 최근 회신 (없으면 마지막 회신)
            let defaultIdx = d.last_offer && d.last_offer.operator ? d.operators.findIndex(o => o.company === d.last_offer.operator) : -1;
            if (defaultIdx < 0) {
                d.operators.forEach((o, i) => {
                    if (o.valid_until && o.valid_until < todayStr) return;
                    if (defaultIdx < 0 || o.price < d.operators[defaultIdx].price) defaultIdx = i;
                });
            }
            if (defaultIdx < 0) defaultIdx = d.operators.length - 1;
            // 유효기간 기본값은 출발 전날을 넘지 않게 (서버도 같은 규칙)
            const capValid = date => {
                if (!d.trip_date) return date;
                const before = new Date(new Date(d.trip_date + 'T00:00:00Z').getTime() - 86400000).toISOString().slice(0, 10);
                const cap = before < todayStr ? todayStr : before;
                return date > cap ? cap : date;
            };
            const ops = d.operators.map((o, i) => {
                const expired = o.valid_until && o.valid_until < todayStr;
                return `
                <label class="qa-op">
                    <input type="radio" name="operator" value="${i}" ${i === defaultIdx ? 'checked' : ''}>
                    <span class="qa-op-body">
                        <span class="qa-op-top"><strong>${esc(o.company)}${o.manual ? ' <span class="qv-small">(직접 입력)</span>' : ''}${o.revised ? ' <span class="qa-tag">수정본</span>' : ''}${o.partial ? ' <span class="qa-tag qa-tag-warn">조건부</span>' : ''}${expired ? ' <span class="qa-tag qa-tag-warn">유효기간 지남</span>' : ''}</strong><span class="qa-op-price">${o.price == null ? '' : won(o.price)}</span></span>
                        ${o.vehicle_mix ? `<small>구성: ${esc(o.vehicle_mix)}</small>` : ''}
                        <small>${esc(o.vehicle)} · ${o.vat_included ? '부가세 포함' : '부가세 별도 (고객 가격에 10% 자동 반영)'}${o.valid_until ? ` · 유효 ${esc(o.valid_until)}` : ''}</small>
                        <small>포함: ${esc(o.included.join(', ') || '없음')}${o.overtime_rate ? ` · 초과 시간당 ${won(o.overtime_rate)}` : ''}${o.free_wait_min ? ` · 공항 무료 대기 ${esc(o.free_wait_min)}분` : ''}</small>
                        ${o.missing_promised.length ? `<small class="qa-warn">⚠️ 고객에게 포함이라고 안내한 ${esc(o.missing_promised.join(', '))} 빠짐 → 가격에 반영하세요</small>` : ''}
                        ${o.notes ? `<small>${o.partial ? '조건' : '메모'}: ${esc(o.notes)}</small>` : ''}
                    </span>
                </label>`;
            }).join('');

            const msgs = d.messages.map(m => {
                if (m.from === 'system') return `<div class="qv-msg qv-msg-system">${esc(SYSTEM[m.type] || m.type)}${m.text ? ' · ' + esc(m.text) : ''}${m.by ? ' · ' + esc(m.by) : ''} · ${esc(m.at)}</div>`;
                const staff = m.from === 'staff';
                // 처리자(by): 담당자가 보낸 답장, 담당자가 대신 기록한 고객 메일
                return `<div class="qv-msg ${staff ? 'qv-msg-mine' : ''}"><span class="qv-msg-who">${staff ? '우리' + (m.by ? ' · ' + esc(m.by) : '') : esc(c.name)}${m.via === 'email' ? ' · 메일로 받음' + (m.by ? ' (' + esc(m.by) + ' 기록)' : '') : ''} · ${esc(m.at)}</span><p>${esc(m.text)}</p></div>`;
            }).join('');
            const last = d.offers[d.offers.length - 1];
            const [icon, todo] = nextAction(d);
            const locked = d.status === 'booked' || d.status === 'closed';
            const offerFields = `
                ${ops ? `<div class="qa-ops">${ops}</div>` : '<p class="qv-small qa-sent">아직 업체 회신이 없습니다. 위에서 업체에 요청하거나, 업체 견적 없이 직접 금액을 넣어 보낼 수도 있습니다.</p>'}
                ${(d.declined || []).length ? `<p class="qv-small qa-sent">🚫 배차 불가: ${d.declined.map(x => `${esc(x.company)}${x.reason ? ' (' + esc(x.reason) + ')' : ''}`).join(', ')}</p>` : ''}
                <div class="form-row qf-row-3">
                    <div class="form-group"><label for="qa-margin-${esc(ref)}">마진 (%)</label><input type="number" id="qa-margin-${esc(ref)}" name="margin" value="${d.margin_percent}" min="0" max="100"></div>
                    <div class="form-group"><label for="qa-price-${esc(ref)}" class="is-required">고객 가격 (원)</label><input type="number" id="qa-price-${esc(ref)}" name="price" min="1000" max="1000000000" step="1" required><small class="op-hint" data-price-breakdown></small></div>
                    <div class="form-group"><label for="qa-valid-${esc(ref)}">유효기간</label><input type="date" id="qa-valid-${esc(ref)}" name="valid_until" min="${todayStr}"></div>
                </div>
                <div class="form-group"><label for="qa-vehicle-${esc(ref)}" class="is-required">차량 (고객에게 보이는 문구)</label><input type="text" id="qa-vehicle-${esc(ref)}" name="vehicle" maxlength="100" required></div>
                <div class="form-group"><label for="qa-note-${esc(ref)}" data-optional="선택">고객에게 한마디</label><textarea id="qa-note-${esc(ref)}" name="note" rows="2" maxlength="1000" placeholder="고객 언어(${esc(c.lang)})로 적어주세요. 예: Price includes all tolls and parking."></textarea></div>
                <button type="submit" class="btn btn-primary btn-large">${last ? '수정 견적 보내기' : '고객에게 보내기'}</button>`;

            root.innerHTML = `
            <div class="quote-form qa-card-info">
                <div class="qv-head">
                    <span class="qv-badge qv-${esc(d.status)}">${esc(STATUS[d.status] || d.status)}</span>
                    <span class="qv-ref">${esc(d.ref)} · ${esc(d.type)}</span>
                </div>
                <div class="qa-next"><span>${icon}</span><p>${esc(todo)}</p></div>
                ${notice ? `<p class="qa-notice ${notice.startsWith('✅') ? 'qa-notice-ok' : ''}">${esc(notice)}</p>` : ''}
                <h2 class="qv-title">${esc(c.name)}${c.org ? ` <span class="qv-small">${esc(c.org)}</span>` : ''}</h2>
                <p class="qv-small qa-assign">담당:
                    ${(d.staff || []).length
                        ? `<select class="qa-select" data-assign aria-label="담당자 배정"><option value="0">배정 안 함</option>${d.staff.map(a => `<option value="${a.id}" ${d.assigned_to && d.assigned_to.id === a.id ? 'selected' : ''}>${esc(a.name)}</option>`).join('')}</select>`
                        : `<strong>${d.assigned_to ? esc(d.assigned_to.name) : '없음'}</strong>`}</p>
                <dl class="qv-dl">
                    <dt>이메일</dt><dd>${esc(c.email)}</dd>
                    <dt>전화</dt><dd>${esc(c.phone)}</dd>
                    <dt>고객 언어</dt><dd>${esc(c.lang)}</dd>
                </dl>
                ${d.contact_masked ? '<p class="qv-small">고객 연락처는 권한이 있는 관리자만 볼 수 있습니다. 답장은 아래 "고객 메시지"로 보내면 메일로 갑니다.</p>' : ''}
                <div class="qa-links">
                    <a href="${esc(d.customer_link)}" target="_blank" rel="noopener">고객 페이지 열기 ↗</a>
                    <button type="button" class="qf-link" data-copy="${esc(d.customer_link)}">고객 링크 복사</button>
                    <button type="button" class="qf-link" data-copy="${esc(d.operator_link)}">업체 회신 링크 복사</button>
                    <button type="button" class="qf-link" data-copy="${esc(d.operator_message)}">업체 요청 전체 복사 (카톡용, 회신 양식 포함)</button>
                </div>
                ${d.last_offer ? `<p class="qv-small qa-last">최근 견적 ${esc(d.last_offer.price)} · ${esc(d.last_offer.vehicle)} · 유효 ${esc(d.last_offer.valid_until)}${d.last_offer.expired ? ' <strong class="qa-warn">(만료)</strong>' : ''}${d.last_offer.operator ? ` · 업체 ${esc(d.last_offer.operator)} ${esc(d.last_offer.operator_price)}` : ''}</p>` : ''}
                ${paymentHtml(d)}
                ${decideHtml(d)}
                <div class="qa-status">
                    ${d.status === 'quoted' && !isInstantPending(d) ? '<button type="button" class="qa-btn" data-accept-email>고객이 메일로 수락함</button>' : ''}
                    ${(d.status === 'accepted' || d.status === 'quoted') && !isInstantPending(d) ? '<input type="text" class="qa-payment" data-payment maxlength="1000" placeholder="결제 안내 (선택, 확정 메일에 들어감 · 비우면 정책 기본 문구)"><button type="button" class="qa-btn qa-btn-primary" data-status="booked">예약 확정</button>' : ''}
                    ${d.status !== 'closed'
                        ? `<select class="qa-select" data-close-reason aria-label="종료 사유">${CLOSE_REASONS.filter(r => d.status === 'booked' || r !== '운행 완료').map(r => `<option>${esc(r)}</option>`).join('')}</select><button type="button" class="qa-btn qa-btn-danger" data-status="closed">종료</button>`
                        : '<button type="button" class="qa-btn" data-status="reopen">다시 열기</button>'}
                </div>
                <hr class="qv-divider">
                <details class="qv-toggle" open>
                    <summary>요청 내용 (업체 요청서)</summary>
                    <pre class="op-sheet">${esc(d.sheet)}</pre>
                    ${d.itinerary ? `<p class="qv-label">고객 일정 원문</p><pre class="op-sheet">${esc(d.itinerary)}</pre>` : ''}
                </details>
            </div>

            <div class="quote-form qa-card-msg">
                <p class="qv-section-title">고객 메시지</p>
                <div class="qv-thread">${msgs || '<p class="qv-small">아직 메시지가 없습니다. 빠진 정보를 물어볼 때도 여기서 보내면 고객에게 메일이 갑니다.</p>'}</div>
                <form class="qv-reply" data-reply>
                    <textarea name="text" rows="3" maxlength="2000" required placeholder="고객 언어(${esc(c.lang)})로 답장 · 고객에게 메일로 갑니다"></textarea>
                    <div class="qv-reply-actions"><button type="submit" class="btn btn-primary">보내기</button></div>
                </form>
                <details class="qv-toggle qa-log">
                    <summary>고객이 메일로 보낸 내용 기록하기</summary>
                    <form class="qv-reply" data-log>
                        <textarea name="text" rows="3" maxlength="4000" required placeholder="고객 메일 내용을 붙여넣으세요. 고객에게 따로 알림은 가지 않습니다."></textarea>
                        <div class="qv-reply-actions"><button type="submit" class="qa-btn">고객 메시지로 기록</button></div>
                    </form>
                </details>
            </div>

            ${locked ? '' : `
            <div class="quote-form qf qa-card-ops">
                <p class="qv-section-title">업체 견적 받기</p>
                <form class="qa-inline" data-request>
                    <label class="qv-label" for="qa-emails-${esc(ref)}">업체에 요청 메일 보내기 (요청서 + 회신 양식이 본문에 들어갑니다)</label>
                    <div class="qa-inline-row">
                        <input type="text" id="qa-emails-${esc(ref)}" name="emails" placeholder="업체 이메일, 여러 곳은 쉼표로 구분" required>
                        <button type="submit" class="qa-btn qa-btn-primary">보내기</button>
                    </div>
                </form>
                ${(d.operator_requests || []).length ? `<p class="qv-small qa-sent">요청 보냄: ${d.operator_requests.map(r => `${esc(r.email)} (${esc(r.at.slice(5))}${r.status !== 'sent' ? ' · 메일 미발송' : ''}) <button type="button" class="qf-link" data-copy="${esc(r.partner_link)}">업체 페이지 링크</button>`).join(', ')}</p>` : ''}
                <details class="qv-toggle">
                    <summary>업체가 메일·카톡·전화로 준 견적 직접 입력</summary>
                    <form class="qa-manual" data-manual>
                        <div class="form-row qf-row-3">
                            <div class="form-group"><label class="is-required">업체명</label><input type="text" name="company" required maxlength="100"></div>
                            <div class="form-group"><label class="is-required">차종</label>
                                <select name="vehicle_type" required><option value="">선택</option>${VEHICLE_TYPES.map(([k, n]) => `<option value="${k}">${n}</option>`).join('')}<option value="other">기타</option></select></div>
                            <div class="form-group"><label class="is-required">대수</label><input type="number" name="vehicle_count" value="1" min="1" max="50" required></div>
                        </div>
                        <div class="form-row qf-row-3">
                            <div class="form-group"><label class="is-required">총액 (원)</label><input type="text" name="total_price" inputmode="numeric" required placeholder="예: 1,250,000 또는 125만"><small class="op-hint" data-manual-preview></small></div>
                            <div class="form-group"><label data-optional="선택">초과 시간당 (원)</label><input type="text" name="overtime_rate" inputmode="numeric" placeholder="예: 5만"></div>
                            <div class="form-group"><label data-optional="선택">견적 유효기간</label><input type="date" name="valid_until" min="${todayStr}"></div>
                        </div>
                        <div class="qf-checks"><span class="qf-checks-label">업체 총액에 포함된 항목 (체크 안 하면 별도로 봅니다)</span>
                            ${[['incl_vat', '부가세'], ['incl_fuel', '유류비'], ['incl_tolls', '톨비'], ['incl_parking', '주차비'], ['incl_insurance', '보험'], ['incl_driver_meals', '기사 식대'], ['incl_driver_lodging', '기사 숙박']]
                                .map(([n, l]) => `<label class="checkbox-label"><input type="checkbox" name="${n}" value="1"> ${l}</label>`).join('')}
                        </div>
                        <div class="form-group"><label data-optional="선택">메모</label><input type="text" name="notes" maxlength="1000" placeholder="예: 카톡으로 받음, 연식 2022"></div>
                        <button type="submit" class="qa-btn qa-btn-primary">업체 견적 저장</button>
                    </form>
                </details>
            </div>`}

            ${d.status === 'accepted' || d.status === 'booked' ? dispatchCard(d) : ''}

            <form class="quote-form qf qa-card-offer" data-offer>
                <p class="qv-section-title">고객 견적</p>
                ${last ? `<p class="qv-small qa-sent">보낸 견적 ${d.offers.length}건 · 최근 ${esc(last.price)} · ${esc(last.created_at)}</p>` : ''}
                ${locked ? `<details class="qv-toggle"><summary>${d.status === 'booked' ? '예약 확정' : '종료'}된 건입니다. 새 견적을 보내면 상태가 "견적 발송"으로 바뀝니다 (펼치기)</summary>${offerFields}</details>` : offerFields}
            </form>

            <div class="quote-form qa-card-notes">
                <p class="qv-section-title">내부 메모 <span class="qv-small">고객에게 보이지 않음</span></p>
                <div class="qa-notes">${(d.notes || []).map(n => `<div class="qa-note"><span class="qv-msg-who">${esc(n.at)}${n.by ? ' · ' + esc(n.by) : ''}</span><p>${esc(n.text)}</p></div>`).join('') || '<p class="qv-small">메모가 없습니다. 업체 통화 내용, 결제 확인 등을 적어두세요.</p>'}</div>
                <form class="qv-reply" data-note>
                    <textarea name="text" rows="2" maxlength="2000" required placeholder="메모 입력"></textarea>
                    <div class="qv-reply-actions"><button type="submit" class="qa-btn">메모 저장</button></div>
                </form>
            </div>`;
            // 넓은 화면 2열: 왼쪽 요청·대화·메모 / 오른쪽 업체·견적 (각 열은 위에서부터 쌓임)
            const cols = { left: document.createElement('div'), right: document.createElement('div') };
            cols.left.className = 'qa-col';
            cols.right.className = 'qa-col';
            [...root.children].forEach(card => (card.matches('.qa-card-ops, .qa-card-dispatch, .qa-card-offer') ? cols.right : cols.left).appendChild(card));
            root.append(cols.left, cols.right);

            dirty = false;
            root.querySelectorAll('input, textarea, select').forEach(el => el.addEventListener('input', () => { dirty = true; }));

            const offerForm = root.querySelector('[data-offer]');
            const f = offerForm.elements;
            let vehicleEdited = false;
            f.vehicle.addEventListener('input', () => { vehicleEdited = true; });
            // 업체 회신 선택·마진 변경 시 고객 가격·차량·유효기간 자동 계산 (손으로 고친 차량 문구는 유지)
            function fillFromOperator(changedOperator) {
                const checked = offerForm.querySelector('input[name="operator"]:checked');
                const op = checked ? d.operators[Number(checked.value)] : null;
                if (!op) {
                    if (!f.valid_until.value) f.valid_until.value = capValid(addDays(d.offer_valid_days));
                    return;
                }
                if (op.price == null) { // 업체 원가 보기 권한이 없으면 가격은 직접 입력
                    if (changedOperator || !vehicleEdited) { f.vehicle.value = op.vehicle; vehicleEdited = false; }
                    f.valid_until.value = capValid(op.valid_until && op.valid_until >= todayStr ? op.valid_until : addDays(d.offer_valid_days));
                    return;
                }
                const margin = Number(f.margin.value) || 0;
                const base = op.vat_included ? op.price : op.price * 1.1; // 부가세 별도면 10% 더한 뒤 마진
                f.price.value = Math.ceil(base * (1 + margin / 100) / 10000) * 10000;
                showBreakdown();
                if (changedOperator || !vehicleEdited) {
                    f.vehicle.value = op.vehicle;
                    vehicleEdited = false;
                }
                f.valid_until.value = capValid(op.valid_until && op.valid_until >= todayStr ? op.valid_until : addDays(d.offer_valid_days));
            }
            // 고객 가격 아래: 업체 원가(부가세 포함 기준)와 차액
            function showBreakdown() {
                const checked = offerForm.querySelector('input[name="operator"]:checked');
                const op = checked ? d.operators[Number(checked.value)] : null;
                const box = offerForm.querySelector('[data-price-breakdown]');
                const price = Number(f.price.value);
                if (!box) return;
                if (!op || !price || op.price == null) { box.textContent = price ? '= ' + won(price) : ''; return; }
                const cost = Math.round(op.vat_included ? op.price : op.price * 1.1);
                box.textContent = `= ${won(price)} · 업체 ${won(cost)}${op.vat_included ? '' : ' (부가세 포함)'} · 차액 ${won(price - cost)}`;
            }
            f.price.addEventListener('input', showBreakdown);
            offerForm.querySelectorAll('input[name="operator"]').forEach(r => r.addEventListener('change', () => fillFromOperator(true)));
            f.margin.addEventListener('input', () => fillFromOperator(false));
            fillFromOperator(true);
            dirty = false;

            offerForm.addEventListener('submit', async e => {
                e.preventDefault();
                const button = offerForm.querySelector('button[type="submit"]');
                const checked = offerForm.querySelector('input[name="operator"]:checked');
                button.disabled = true;
                button.textContent = '보내는 중...';
                try {
                    const res = await api('POST', {
                        action: 'offer',
                        operator_index: checked ? d.operators[Number(checked.value)].index : null,
                        margin: f.margin.value,
                        price: f.price.value, vehicle: f.vehicle.value, note: f.note.value, valid_until: f.valid_until.value
                    });
                    notice = MAIL_NOTICE[res.mail] || '✅ 고객에게 견적을 보냈습니다.';
                    load(true);
                } catch (err) {
                    notice = '⚠️ ' + errorText(err);
                    button.disabled = false;
                    button.textContent = '다시 보내기';
                    showNotice();
                }
            });

            root.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', () => {
                const label = btn.textContent;
                navigator.clipboard.writeText(btn.dataset.copy).then(() => {
                    btn.textContent = '복사됨 ✓';
                    setTimeout(() => { btn.textContent = label; }, 1500);
                });
            }));

            root.querySelectorAll('[data-status]').forEach(btn => {
                const status = btn.dataset.status;
                confirmClick(btn, btn.textContent, async () => {
                    const reasonEl = root.querySelector('[data-close-reason]');
                    const paymentEl = root.querySelector('[data-payment]');
                    const res = await api('POST', { action: 'status', status, reason: status === 'closed' && reasonEl ? reasonEl.value : '', payment: status === 'booked' && paymentEl ? paymentEl.value : '' });
                    notice = MAIL_NOTICE[res.mail] || ({ booked: '✅ 예약 확정했습니다. 고객에게 확정 메일을 보냈습니다.', closed: '✅ 종료했습니다.', reopen: '✅ 다시 열었습니다.' })[status];
                    load(true);
                });
            });

            if (isInstantPending(d)) root.classList.add('qa-tools-hidden');
            const tools = root.querySelector('[data-tools]');
            if (tools) {
                tools.addEventListener('click', () => {
                    const hidden = root.classList.toggle('qa-tools-hidden');
                    tools.textContent = '업체 요청·직접 견적 도구 ' + (hidden ? '보기' : '숨기기');
                });
            }
            root.querySelectorAll('[data-decide]').forEach(btn => {
                confirmClick(btn, btn.textContent, async () => {
                    const decision = btn.dataset.decide;
                    const reasonEl = root.querySelector('[data-reject-reason]');
                    const res = await api('POST', { action: 'decide', decision, reason: decision === 'reject' && reasonEl ? reasonEl.value : '' });
                    notice = decision === 'accept'
                        ? (res.mail === 'sent' ? '✅ 수락했습니다. 고객에게 예약 확정 메일을 보냈습니다.' : '✅ 수락했습니다. ⚠️ 확정 메일은 가지 않았습니다.')
                        : `✅ 거절했습니다.${res.refunded ? ' ' + won(res.refunded) + ' 전액 환불했고' : ''} 고객에게 안내 메일을 ${res.mail === 'sent' ? '보냈습니다' : '보내지 못했습니다 ⚠️'}.`;
                    load(true);
                });
            });

            const acceptEmail = root.querySelector('[data-accept-email]');
            if (acceptEmail) {
                confirmClick(acceptEmail, acceptEmail.textContent, async () => {
                    await api('POST', { action: 'accept_on_behalf' });
                    notice = '✅ 고객 수락으로 기록했습니다. 업체 확정 후 [예약 확정]을 눌러주세요.';
                    load(true);
                });
            }

            // 환불: 실수 방지를 위해 두 번 눌러야 실행
            root.querySelectorAll('[data-refund]').forEach(form => {
                const btn = form.querySelector('button');
                form.addEventListener('submit', async e => {
                    e.preventDefault();
                    if (!btn.dataset.armed) {
                        btn.dataset.armed = '1';
                        btn.textContent = '한 번 더 누르면 환불';
                        setTimeout(() => { delete btn.dataset.armed; btn.textContent = '환불'; }, 4000);
                        return;
                    }
                    btn.disabled = true;
                    try {
                        const res = await api('POST', { action: 'refund', order_id: form.dataset.refund, amount: form.elements.amount.value, reason: form.elements.reason.value });
                        notice = res.mail === 'sent' ? '✅ 환불했습니다. 고객에게 환불 안내 메일을 보냈습니다.' : '✅ 환불했습니다. ⚠️ 고객 메일은 가지 않았습니다.';
                        load(true);
                    } catch (err) {
                        notice = '⚠️ 환불 실패: ' + errorText(err);
                        btn.disabled = false;
                        showNotice();
                    }
                });
            });

            // 보내고 다시 불러오는 폼들
            function bindForm(selector, buildBody, done) {
                const form = root.querySelector(selector);
                if (!form) return;
                form.addEventListener('submit', async e => {
                    e.preventDefault();
                    const button = form.querySelector('button[type="submit"]');
                    button.disabled = true;
                    try {
                        const res = await api('POST', buildBody(form));
                        notice = done(res);
                        load(true);
                    } catch (err) {
                        notice = '⚠️ ' + errorText(err);
                        button.disabled = false;
                        showNotice();
                    }
                });
            }
            bindForm('[data-request]', form => ({ action: 'request_operators', emails: form.elements.emails.value }), res => {
                const failed = Object.keys(res.sent || {}).filter(k => res.sent[k] !== 'sent');
                const invalid = res.invalid || [];
                if (failed.length) return `⚠️ 메일이 가지 않은 곳: ${failed.join(', ')} · [업체 요청서 + 링크 복사]로 카톡 등으로 보내주세요.`;
                return '✅ 업체에 요청 메일을 보냈습니다.' + (invalid.length ? ` (주소 형식이 틀려 뺀 것: ${invalid.join(', ')})` : '');
            });
            bindForm('[data-manual]', form => ({ action: 'operator_manual', fields: Object.fromEntries(new FormData(form)) }), () => '✅ 업체 견적을 저장했습니다. "고객 견적"에서 선택해 보낼 수 있습니다.');
            const manual = root.querySelector('[data-manual]');
            if (manual) {
                manual.elements.total_price.addEventListener('input', () => {
                    const v = manual.elements.total_price.value;
                    const n = parseKrw(v);
                    const box = manual.querySelector('[data-manual-preview]');
                    box.textContent = v === '' ? '' : isNaN(n) ? '금액을 숫자로 적어주세요 (예: 1,250,000 또는 125만)' : '= ' + won(n);
                    box.classList.toggle('op-hint-error', v !== '' && isNaN(n));
                });
            }
            bindForm('[data-confirm]', form => ({ action: 'operator_confirm', email: form.elements.email.value.trim() }), res => MAIL_NOTICE_OPERATOR[res.mail] || '✅ 업체에 확정 메일을 보냈습니다. 배차 정보는 업체 페이지나 메일 답장으로 옵니다.');
            bindForm('[data-dispatch]', form => ({ action: 'dispatch', fields: Object.fromEntries(new FormData(form)) }), () => '✅ 배차 정보를 기록했습니다.');
            bindForm('[data-log]', form => ({ action: 'log_customer', text: form.elements.text.value }), () => '✅ 고객 메시지로 기록했습니다.');
            bindForm('[data-note]', form => ({ action: 'note', text: form.elements.text.value }), () => '✅ 메모를 저장했습니다.');
            bindForm('[data-reply]', form => ({ action: 'comment', text: form.elements.text.value }), res => MAIL_NOTICE[res.mail] || '✅ 고객에게 답장을 보냈습니다.');

            const assign = root.querySelector('[data-assign]');
            if (assign) {
                assign.addEventListener('change', async () => {
                    assign.disabled = true;
                    try {
                        await api('POST', { action: 'assign', account_id: Number(assign.value) });
                        notice = Number(assign.value) ? `✅ 담당자를 ${assign.selectedOptions[0].textContent}(으)로 정했습니다.` : '✅ 담당자 배정을 풀었습니다.';
                        load(true);
                    } catch (err) {
                        notice = '⚠️ ' + errorText(err);
                        load(true);
                    }
                });
            }
            applyPerms(root, (d.me && d.me.perms) || ['*']);
        }

        // 다시 그리지 않고 안내만 갱신 (입력 내용 유지)
        function showNotice() {
            let el = root.querySelector('.qa-notice');
            if (!el) {
                el = document.createElement('p');
                root.querySelector('.qa-next').after(el);
            }
            el.className = 'qa-notice' + (notice.startsWith('✅') ? ' qa-notice-ok' : '');
            el.textContent = notice;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        async function load(keepNotice) {
            if (!keepNotice) notice = '';
            try {
                render(await api('GET'));
                if (opts.onChange) opts.onChange();
            } catch (err) {
                root.innerHTML = `<div class="quote-form op-card"><p class="op-status op-error">${esc(err.status === 401 ? '로그인이 만료됐습니다. 관리센터에 다시 로그인해 주세요.' : err.status === 403 ? errorText(err) : err.status === 404 ? '이 접수번호의 요청을 찾을 수 없습니다.' : '견적을 불러오지 못했습니다. ' + errorText(err))}</p></div>`;
                if (err.status === 401 && opts.onLoginRequired) opts.onLoginRequired();
            }
        }

        const onVisible = () => {
            // 입력 중이면 다시 그리지 않음 (탭을 오가며 복사해 오는 동안 내용이 사라지지 않게)
            if (document.visibilityState === 'visible' && root.isConnected && !dirty) load(true);
        };
        document.addEventListener('visibilitychange', onVisible);
        load();
        return {
            reload: () => load(true),
            destroy: () => document.removeEventListener('visibilitychange', onVisible)
        };
    }

    window.KBCQuoteAdmin = { mount };
})();
