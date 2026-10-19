/**
 * 업체센터 (partner.html). 관리센터(admin.html · admin-dashboard.js)와 같은 화면 구성:
 * 상단바 · 사이드바 보기 · 요약 카드 · 단계 탭 · 필터 표 · 행을 누르면 같은 자리에 상세(#ref=접수번호).
 * 링크의 e(업체 메일)·t(토큰)로 partner-api.php 에서 이 업체에 할당된 건만 받아옵니다.
 * 견적 회신은 회신 폼(operator-quote.html)으로, 확정 운행의 배차 정보는 상세에서 제출합니다.
 */
(function () {
    'use strict';

    const PAGE_SIZE = 20;
    const STAGES = {
        waiting: { label: '회신 필요', badge: 'warning' },
        replied: { label: '검토 중', badge: 'info' },
        declined: { label: '불가 회신', badge: 'neutral' },
        selected: { label: '선정 · 확정 처리 중', badge: 'info' },
        booked: { label: '확정 운행', badge: 'success' },
        done: { label: '운행 완료', badge: 'neutral' },
        cancelled: { label: '취소됨', badge: 'danger' },
        closed: { label: '마감', badge: 'neutral' }
    };
    const PAST = ['done', 'cancelled', 'closed'];
    const VIEWS = {
        all: { title: '전체', match: () => true },
        waiting: { title: '회신 필요', match: r => r.stage === 'waiting' },
        replied: { title: '보낸 견적', match: r => ['replied', 'declined', 'selected'].includes(r.stage) },
        booked: { title: '확정 운행', match: r => r.stage === 'booked' },
        dispatch: { title: '배차 정보 필요', match: r => r.needs_dispatch },
        past: { title: '지난 건', match: r => PAST.includes(r.stage) }
    };
    const SUMMARY = [
        { key: 'waiting', label: '회신 필요', view: 'waiting', alert: true },
        { key: 'replied', label: '검토 중', stage: 'replied' },
        { key: 'selected', label: '선정 · 확정 처리 중', stage: 'selected' },
        { key: 'booked', label: '확정 운행', view: 'booked' },
        { key: 'dispatch_needed', label: '배차 정보 필요', view: 'dispatch', alert: true },
        { key: 'month_trips', label: '이번 달 운행', view: 'booked' }
    ];
    const FIELD_LABELS = { vehicles: '차량번호', driver_name: '기사 이름', driver_phone: '기사 연락처' };

    const params = new URLSearchParams(window.location.search);
    const email = params.get('e') || '';
    const token = params.get('t') || '';
    const $ = sel => document.querySelector(sel);
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const won = n => '₩' + Number(n).toLocaleString('ko-KR');
    const todayKst = () => new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 10);
    const state = { rows: [], stats: {}, view: 'all', stage: '', type: '', q: '', sort: 'trip', page: 1, loadedAt: null };
    let detailRef = null;
    let dirty = false; // 배차 입력 중이면 자동 새로고침으로 지우지 않음

    async function api(method, body, query) {
        const qs = `?e=${encodeURIComponent(email)}&t=${encodeURIComponent(token)}` + (query || '');
        const res = await fetch('partner-api.php' + (method === 'GET' ? qs : ''), method === 'GET' ? {} : {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) throw Object.assign(new Error(data.error || res.status), { status: res.status, data });
        return data;
    }

    function toast(message) {
        const el = $('[data-toast]');
        el.textContent = message;
        el.hidden = false;
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => { el.hidden = true; }, 2200);
    }

    // ---------- 링크 다시 받기 (관리센터의 로그인 자리) ----------
    function showLinkForm(message) {
        $('[data-app]').hidden = true;
        $('[data-login]').hidden = false;
        const err = $('[data-login-error]');
        err.hidden = !message;
        err.textContent = message || '';
        if (email) $('[data-link-form]').elements.email.value = email;
    }

    $('[data-link-form]').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        const button = form.querySelector('button');
        const result = $('[data-link-result]');
        button.disabled = true;
        try {
            await api('POST', { action: 'link', email: form.elements.email.value.trim() });
            result.textContent = '✅ 요청을 받았습니다. 저희가 견적을 요청드린 주소라면 몇 분 안에 링크가 도착합니다 (스팸함도 확인해 주세요).';
        } catch (err) {
            result.textContent = err.status === 429 ? '요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.' : err.status === 422 ? '메일 주소를 확인해 주세요.' : '보내지 못했습니다. 잠시 후 다시 시도해 주세요.';
        }
        result.hidden = false;
        button.disabled = false;
    });

    // ---------- 목록 ----------
    async function load() {
        try {
            const data = await api('GET');
            state.rows = data.rows;
            state.stats = data.stats;
            state.loadedAt = new Date();
            const c = data.company;
            $('[data-who]').textContent = c ? `${c.name} · ${c.contact_name}` : data.email;
            $('[data-who]').title = data.email;
            $('[data-contact]').textContent = data.our_contact || 'Korea Bus Charter';
            $('[data-login]').hidden = true;
            $('[data-app]').hidden = false;
            if (!detailRef) render();
            else renderCounts();
            onHash();
            return true;
        } catch (err) {
            if (err.status === 403) showLinkForm('링크가 올바르지 않습니다. 받으신 메일의 링크 전체를 다시 열거나, 아래에서 링크를 다시 받으세요.');
            else toast('불러오지 못했습니다. 잠시 후 다시 시도하세요.');
            return false;
        }
    }

    function tripKey(r) {
        if (!r.trip_date) return '3';
        return (r.trip_date < todayKst() ? '2' : '1') + r.trip_date;
    }

    function filtered() {
        const q = state.q.trim().toLowerCase();
        const rows = state.rows.filter(r =>
            VIEWS[state.view].match(r)
            && (!state.stage || r.stage === state.stage)
            && (!state.type || r.type === state.type)
            && (!q || [r.ref, r.route, r.type_label, r.vehicle, r.mine && r.mine.vehicle_label].join(' ').toLowerCase().includes(q)));
        const by = {
            trip: (a, b) => tripKey(a).localeCompare(tripKey(b)),
            requested: (a, b) => b.requested_at.localeCompare(a.requested_at),
            activity: (a, b) => b.last_activity.localeCompare(a.last_activity)
        };
        return rows.sort(by[state.sort]);
    }

    function renderCounts() {
        document.querySelectorAll('[data-count]').forEach(el => {
            const n = state.rows.filter(VIEWS[el.dataset.count].match).length;
            el.textContent = n || '';
            el.hidden = !n;
        });
    }

    function render() {
        const rows = filtered();
        const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
        state.page = Math.min(state.page, pages);
        const pageRows = rows.slice((state.page - 1) * PAGE_SIZE, state.page * PAGE_SIZE);

        $('[data-title]').textContent = VIEWS[state.view].title + (state.stage ? ' · ' + STAGES[state.stage].label : '');
        $('[data-updated]').textContent = state.loadedAt ? `마지막 갱신 ${state.loadedAt.toLocaleTimeString('ko-KR')} · 1분마다 자동 갱신` : '';
        document.querySelectorAll('[data-view]').forEach(a => a.classList.toggle('active', a.dataset.view === state.view));
        renderCounts();

        $('[data-summary]').innerHTML = SUMMARY.map(s => {
            const value = state.stats[s.key] || 0;
            const active = s.stage ? state.stage === s.stage : (!state.stage && state.view === s.view && s.key !== 'month_trips');
            return `<button type="button" class="${active ? 'active' : ''}" data-kpi="${s.key}">
                <span class="ad-summary-label">${esc(s.label)}</span>
                <span class="ad-summary-value ${s.alert && value ? 'alert' : ''}">${value}</span></button>`;
        }).join('');

        const inView = state.rows.filter(VIEWS[state.view].match);
        $('[data-tabs]').innerHTML = [['', '전체', inView.length]].concat(Object.keys(STAGES).map(k => [k, STAGES[k].label, inView.filter(r => r.stage === k).length]))
            .filter(([k, , n]) => !k || n)
            .map(([k, label, n]) => `<button type="button" class="ad-tab ${state.stage === k ? 'active' : ''}" data-stage="${k}">${esc(label)}<span>${n}</span></button>`).join('');

        $('[data-rows]').innerHTML = pageRows.length ? pageRows.map(rowHtml).join('')
            : `<tr><td colspan="8" class="ad-empty">${state.rows.length ? '조건에 맞는 건이 없습니다.' : '아직 이 메일 주소로 받은 요청이 없습니다.'}</td></tr>`;

        const btns = [`<button type="button" class="ad-page-btn" data-page="${state.page - 1}" ${state.page === 1 ? 'disabled' : ''}>‹</button>`];
        for (let p = Math.max(1, state.page - 4); p <= Math.min(pages, state.page + 4); p++) {
            btns.push(`<button type="button" class="ad-page-btn ${p === state.page ? 'active' : ''}" data-page="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="ad-page-btn" data-page="${state.page + 1}" ${state.page === pages ? 'disabled' : ''}>›</button>`);
        $('[data-paging]').innerHTML = `<span>총 ${rows.length}건</span><div class="ad-paging-btns">${btns.join('')}</div>`;
    }

    function dday(date) {
        if (!date) return null;
        const diff = Math.round((Date.parse(date + 'T00:00:00Z') - Date.parse(todayKst() + 'T00:00:00Z')) / 86400000);
        return diff >= 0 ? diff : null;
    }

    function rowHtml(r) {
        const stage = STAGES[r.stage];
        const left = PAST.includes(r.stage) ? null : dday(r.trip_date);
        const ddayHtml = left === null ? '' : `<span class="ad-dday ${left <= 7 ? 'soon' : ''}">${left === 0 ? 'D-Day' : 'D-' + left}</span>`;
        const m = r.mine;
        const mine = !m ? '<span class="ad-muted">—</span>'
            : m.availability === 'unavailable' ? '<span class="ad-muted">불가</span>'
                : `${esc(won(m.total_price))}<span class="ad-muted">${m.incl_vat ? '부가세 포함' : '부가세 별도'}</span>`;
        const dispatch = r.stage !== 'booked' ? '<span class="ad-muted">—</span>'
            : r.needs_dispatch ? '<span class="ad-badge danger">입력 필요</span>' : `<span class="ad-badge success">받음</span><span class="ad-muted">${esc(r.dispatch_at.slice(5))}</span>`;
        const action = r.reply_link
            ? `<a class="ad-btn ad-btn-sm ${r.stage === 'waiting' ? 'ad-btn-primary' : ''}" href="${esc(r.reply_link)}" data-stop>${r.stage === 'waiting' ? '견적 보내기' : '견적 수정'}</a>`
            : r.needs_dispatch ? '<button type="button" class="ad-btn ad-btn-sm ad-btn-primary">배차 입력</button>' : '';
        return `<tr data-open data-ref="${esc(r.ref)}">
            <td>${r.stage === 'waiting' || r.needs_dispatch ? '<span class="ad-dot" title="할 일"></span>' : ''}<span class="ad-strong">${esc((r.requested_at || '').slice(5) || '—')}</span><span class="ad-muted">${esc(r.ref)}</span></td>
            <td>${esc(r.type_label)}<span class="ad-muted">${esc(r.trip_date || '일정 원문 참고')}${ddayHtml}</span></td>
            <td>${r.pax ? esc(r.pax) + '명' : '—'}<span class="ad-muted">${esc(r.route || r.vehicle || '')}</span></td>
            <td class="num">${mine}</td>
            <td><span class="ad-badge ${stage.badge}">${esc(stage.label)}</span></td>
            <td>${dispatch}</td>
            <td><span class="ad-muted">${esc(r.last_activity)}</span></td>
            <td><div class="ad-row-actions">${action}</div></td>
        </tr>`;
    }

    // ---------- 상세 ----------
    function nextAction(d) {
        switch (d.stage) {
            case 'waiting': return ['📨', '견적 회신을 기다리고 있습니다. 아래 [견적 보내기]로 1분이면 보낼 수 있습니다 (메일 답장·카톡도 됩니다).'];
            case 'replied': return ['⏳', '보내주신 견적을 고객에게 전달했거나 검토 중입니다. 금액·조건이 바뀌면 [견적 수정]으로 다시 보내주세요.'];
            case 'declined': return ['🚫', '불가로 회신하셨습니다. 가능해지면 [견적 수정]으로 다시 보내주세요.'];
            case 'selected': return ['🎯', '고객이 이 업체의 견적을 선택했습니다. 담당자가 곧 확정 메일을 보내드립니다. 차량을 잡아두세요.'];
            case 'booked': return d.dispatches.length
                ? ['📌', '확정 운행입니다. 차량·기사가 바뀌면 배차 정보를 수정해 주세요. 지연·사고는 바로 저희에게 연락해 주세요.']
                : ['🚌', '확정 운행입니다. 출발 전날까지 배차 정보(차량번호·기사 이름·연락처)를 보내주세요.'];
            case 'done': return ['✅', '운행이 완료된 건입니다. 감사합니다.'];
            case 'cancelled': return ['⚠️', '확정 후 취소된 건입니다. 자세한 내용은 담당자에게 문의해 주세요.'];
            default: return ['🗂', '마감된 건입니다 (다른 업체로 진행·고객 취소·일정 지남).'];
        }
    }

    function dispatchForm(ref, last) {
        return `
            <form class="qa-manual qf" data-dispatch>
                <div class="form-group"><label class="is-required" for="pd-v">차량번호 (여러 대면 쉼표로)</label><input type="text" id="pd-v" name="vehicles" maxlength="300" required value="${esc(last ? last.vehicles : '')}" placeholder="예: 서울70바1234"></div>
                <div class="form-row">
                    <div class="form-group"><label class="is-required" for="pd-n">기사 이름</label><input type="text" id="pd-n" name="driver_name" maxlength="100" required value="${esc(last ? last.driver_name : '')}" placeholder="여러 대면 쉼표로"></div>
                    <div class="form-group"><label class="is-required" for="pd-p">기사 연락처</label><input type="text" id="pd-p" name="driver_phone" maxlength="100" required inputmode="tel" value="${esc(last ? last.driver_phone : '')}" placeholder="예: 010-1234-5678"></div>
                </div>
                <div class="form-group"><label data-optional="선택" for="pd-m">메모</label><input type="text" id="pd-m" name="notes" maxlength="1000" value="${esc(last && last.notes ? last.notes : '')}" placeholder="예: 영어 가능 기사, 차량 변경 사유"></div>
                <button type="submit" class="qa-btn qa-btn-primary">${last ? '배차 정보 수정' : '배차 정보 보내기'}</button>
            </form>`;
    }

    function renderDetail(d, notice) {
        const root = $('[data-detail-root]');
        const st = STAGES[d.stage];
        const [icon, todo] = nextAction(d);
        const b = d.booking;
        const quotes = d.my_quotes.map((q, i) => `
            <div class="qa-note">
                <span class="qv-msg-who">${esc(q.received_at)}${i === 0 ? ' · <strong>최신</strong>' : ''}${q.source === 'manual' ? ' · 담당자가 대신 입력' : ''} · ${esc(q.contact_name)}</span>
                <p>${q.availability === 'unavailable' ? '불가' : `<strong>${esc(won(q.total_price))}</strong> (${q.incl_vat ? '부가세 포함' : '부가세 별도'}) · ${esc(q.vehicle_label)}${q.availability === 'partial' ? ' · 조건부' : ''}`}
                ${q.vehicle_mix ? `<br><span class="qv-small">구성: ${esc(q.vehicle_mix)}</span>` : ''}
                ${q.included.length ? `<br><span class="qv-small">포함: ${esc(q.included.join(', '))}</span>` : ''}
                ${q.valid_until ? `<br><span class="qv-small">유효 ${esc(q.valid_until)}</span>` : ''}
                ${q.notes ? `<br><span class="qv-small">${esc(q.notes)}</span>` : ''}</p>
            </div>`).join('');
        const history = d.dispatches.map((x, i) => `
            <div class="qa-note">
                <span class="qv-msg-who">${esc(x.at)} · ${x.via === 'staff' ? '담당자 기록' : '업체 제출'}${i === 0 ? ' · <strong>현재</strong>' : ''}</span>
                <p>${esc(x.vehicles)} · ${esc(x.driver_name)} ${esc(x.driver_phone)}${x.notes ? `<br><span class="qv-small">${esc(x.notes)}</span>` : ''}</p>
            </div>`).join('');

        root.innerHTML = `
            <div class="quote-form pc-card-info">
                <div class="qv-head">
                    <span class="ad-badge ${st.badge}">${esc(st.label)}</span>
                    <span class="qv-ref">${esc(d.ref)} · ${esc(d.type_label)}</span>
                </div>
                <div class="qa-next"><span>${icon}</span><p>${esc(todo)}</p></div>
                ${notice ? `<p class="qa-notice ${notice.startsWith('✅') ? 'qa-notice-ok' : ''}">${esc(notice)}</p>` : ''}
                <dl class="qv-dl">
                    <dt>이용일</dt><dd>${esc(d.trip_label || '일정 원문 참고')}</dd>
                    ${d.route ? `<dt>구간</dt><dd>${esc(d.route)}</dd>` : ''}
                    ${d.pax ? `<dt>인원</dt><dd>${esc(d.pax)}명</dd>` : ''}
                    ${d.requested_at ? `<dt>요청 받음</dt><dd>${esc(d.requested_at)}</dd>` : ''}
                </dl>
                ${d.reply_link ? `<div class="qa-status"><a class="qa-btn qa-btn-primary" href="${esc(d.reply_link)}">${d.my_quotes.length ? '견적 수정' : '견적 보내기'}</a></div>` : ''}
                <hr class="qv-divider">
                <details class="qv-toggle" open>
                    <summary>요청 내용 (요청서)</summary>
                    <pre class="op-sheet">${esc(d.sheet)}</pre>
                    ${d.itinerary ? `<p class="qv-label">고객 일정 원문</p><pre class="op-sheet">${esc(d.itinerary)}</pre>` : ''}
                </details>
            </div>

            <div class="quote-form pc-card-quotes">
                <p class="qv-section-title">보낸 견적 <span class="qv-small">${d.my_quotes.length ? d.my_quotes.length + '건, 최신본이 유효' : ''}</span></p>
                <div class="qa-notes">${quotes || '<p class="qv-small">아직 보낸 견적이 없습니다.</p>'}</div>
            </div>

            ${b ? `
            <div class="quote-form pc-card-booking">
                <p class="qv-section-title">확정 내용</p>
                <dl class="qv-dl">
                    ${b.operator_price ? `<dt>확정 금액</dt><dd><strong>${esc(won(b.operator_price))}</strong> (${b.operator_vat_included ? '부가세 포함' : '부가세 별도'}, 보내주신 견적 기준)</dd>` : ''}
                    ${b.confirmed_at ? `<dt>확정 메일</dt><dd>${esc(b.confirmed_at)}</dd>` : ''}
                    ${b.customer ? `<dt>현장 연락처</dt><dd>${esc(b.customer.name)}${b.customer.phone ? ` · <a href="tel:${esc(b.customer.phone.replace(/[^\d+]/g, ''))}">${esc(b.customer.phone)}</a>` : ' · 전화번호 없음 (당일 연락은 저희를 통해 주세요)'}</dd>` : ''}
                    ${b.closed_reason ? `<dt>상태</dt><dd>${esc(b.closed_reason)}</dd>` : ''}
                </dl>
                ${b.customer ? '<p class="qv-small">고객 연락처는 운행 연락 목적으로만 사용해 주세요. 결제·일정 변경은 저희를 통해 진행합니다.</p>' : ''}
            </div>

            <div class="quote-form pc-card-dispatch">
                <p class="qv-section-title">배차 정보 ${d.stage === 'booked' && !d.dispatches.length ? '<span class="ad-badge danger">입력 필요</span>' : ''}</p>
                ${history ? `<div class="qa-notes">${history}</div>` : '<p class="qv-small">아직 보낸 배차 정보가 없습니다. 메일 답장으로 보내셔도 됩니다.</p>'}
                ${d.stage === 'booked' ? (d.dispatches.length
                    ? `<details class="qv-toggle"><summary>배차 정보 수정</summary>${dispatchForm(d.ref, d.dispatches[0])}</details>`
                    : dispatchForm(d.ref, null)) : ''}
            </div>` : ''}`;

        // 관리센터 상세와 같은 2열: 왼쪽 요청·견적 / 오른쪽 확정·배차
        const cols = { left: document.createElement('div'), right: document.createElement('div') };
        cols.left.className = 'qa-col';
        cols.right.className = 'qa-col';
        [...root.children].forEach(card => (card.matches('.pc-card-booking, .pc-card-dispatch') ? cols.right : cols.left).appendChild(card));
        root.append(cols.left, cols.right);

        dirty = false;
        root.querySelectorAll('input, textarea').forEach(el => el.addEventListener('input', () => { dirty = true; }));
        const form = root.querySelector('[data-dispatch]');
        if (form) form.addEventListener('submit', submitDispatch);
    }

    async function submitDispatch(e) {
        e.preventDefault();
        const form = e.target;
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            await api('POST', { action: 'dispatch', e: email, t: token, ref: detailRef, fields: Object.fromEntries(new FormData(form)) });
            await loadDetail('✅ 배차 정보를 보냈습니다. 감사합니다.');
            refreshListQuietly();
        } catch (err) {
            const msg = err.status === 422
                ? '확인해 주세요: ' + ((err.data && err.data.fields) || []).map(f => FIELD_LABELS[f] || f).join(', ')
                : err.status === 409 ? '이 운행은 지금 확정 상태가 아닙니다. 새로고침하거나 담당자에게 문의해 주세요.'
                    : err.status === 429 ? '요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.' : '보내지 못했습니다. 잠시 후 다시 시도해 주세요.';
            showNotice('⚠️ ' + msg);
            button.disabled = false;
        }
    }

    function showNotice(text) {
        const root = $('[data-detail-root]');
        let el = root.querySelector('.qa-notice');
        if (!el) {
            el = document.createElement('p');
            root.querySelector('.qa-next').after(el);
        }
        el.className = 'qa-notice' + (text.startsWith('✅') ? ' qa-notice-ok' : '');
        el.textContent = text;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    async function loadDetail(notice) {
        const ref = detailRef;
        try {
            const d = await api('GET', null, '&ref=' + encodeURIComponent(ref));
            if (ref !== detailRef) return;
            $('[data-detail-title]').textContent = `${d.type_label} · ${d.ref}`;
            renderDetail(d, notice);
        } catch (err) {
            if (err.status === 403) return showLinkForm('링크가 올바르지 않습니다.');
            $('[data-detail-root]').innerHTML = `<div class="quote-form"><p class="op-status op-error">${esc(err.status === 404 ? '이 업체에 할당된 건이 아니거나 찾을 수 없습니다.' : '불러오지 못했습니다. 잠시 후 다시 시도해 주세요.')}</p></div>`;
        }
    }

    function openDetail(ref) {
        detailRef = ref;
        $('[data-list]').hidden = true;
        $('[data-detail]').hidden = false;
        $('[data-detail-title]').textContent = ref;
        $('[data-detail-root]').innerHTML = '<p class="ad-muted">불러오는 중...</p>';
        document.querySelector('[data-sidebar]').classList.remove('open');
        if (window.location.hash !== '#ref=' + ref) history.pushState(null, '', '#ref=' + ref);
        window.scrollTo(0, 0);
        loadDetail();
    }

    function closeDetail(keepHash) {
        detailRef = null;
        $('[data-detail]').hidden = true;
        $('[data-list]').hidden = false;
        $('[data-detail-root]').innerHTML = '';
        if (!keepHash) history.pushState(null, '', '#' + state.view);
        render();
    }

    let quietTimer = null;
    function refreshListQuietly() {
        clearTimeout(quietTimer);
        quietTimer = setTimeout(() => load().catch(() => {}), 300);
    }

    function onHash() {
        const m = window.location.hash.match(/^#ref=(kbc-[\w-]+)/i);
        if (m) {
            if (detailRef !== m[1].toUpperCase()) openDetail(m[1].toUpperCase());
            return;
        }
        if (detailRef) closeDetail(true);
        const view = window.location.hash.slice(1);
        if (VIEWS[view] && view !== state.view) setView(view);
    }
    window.addEventListener('popstate', onHash);
    window.addEventListener('hashchange', onHash);

    function setView(view, stage) {
        if (detailRef) closeDetail(true);
        state.view = view;
        state.stage = stage || '';
        state.page = 1;
        if (window.location.hash !== '#' + view) history.replaceState(null, '', '#' + view);
        document.querySelector('[data-sidebar]').classList.remove('open');
        render();
    }

    document.addEventListener('click', e => {
        if (e.target.closest('[data-stop]')) return; // 표 안의 [견적 보내기] 링크는 상세를 열지 않고 회신 폼으로
        const view = e.target.closest('[data-view]');
        if (view) {
            e.preventDefault();
            setView(view.dataset.view);
            return;
        }
        const kpi = e.target.closest('[data-kpi]');
        if (kpi) {
            const s = SUMMARY.find(x => x.key === kpi.dataset.kpi);
            setView(s.view || 'all', s.stage);
            return;
        }
        const tab = e.target.closest('[data-stage]');
        if (tab) {
            state.stage = tab.dataset.stage;
            state.page = 1;
            render();
            return;
        }
        const page = e.target.closest('[data-page]');
        if (page && !page.disabled) {
            state.page = Number(page.dataset.page);
            render();
            return;
        }
        const row = e.target.closest('[data-open]');
        if (row) openDetail(row.dataset.ref);
    });

    $('[data-back]').addEventListener('click', () => closeDetail());
    $('[data-detail-refresh]').addEventListener('click', () => { if (detailRef) loadDetail(); });
    $('[data-type]').addEventListener('change', e => { state.type = e.target.value; state.page = 1; render(); });
    $('[data-sort]').addEventListener('change', e => { state.sort = e.target.value; render(); });
    $('[data-search]').addEventListener('input', e => { state.q = e.target.value; state.page = 1; render(); });
    $('[data-refresh]').addEventListener('click', () => load().then(ok => { if (ok) toast('새로고침했습니다'); }));
    $('[data-menu-toggle]').addEventListener('click', () => document.querySelector('[data-sidebar]').classList.toggle('open'));

    // 지금 보이는 목록을 CSV 로 (정산 대조용, 엑셀 한글 깨짐 방지 BOM)
    $('[data-export]').addEventListener('click', () => {
        const head = ['접수번호', '요청 받음', '상태', '유형', '이용일', '인원', '구간', '보낸 견적(원)', '부가세', '차량', '배차'];
        const cell = v => {
            let t = String(v == null ? '' : v);
            if (/^[=+\-@]/.test(t)) t = "'" + t;
            return `"${t.replace(/"/g, '""')}"`;
        };
        const lines = filtered().map(r => [r.ref, r.requested_at, STAGES[r.stage].label, r.type_label, r.trip_date, r.pax, r.route,
            r.mine && r.mine.total_price, r.mine ? (r.mine.incl_vat ? '포함' : '별도') : '', r.mine && r.mine.vehicle_label,
            r.stage === 'booked' ? (r.needs_dispatch ? '입력 필요' : '받음 ' + r.dispatch_at) : ''].map(cell).join(','));
        const blob = new Blob(['﻿' + [head.map(cell).join(',')].concat(lines).join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `업체센터_${todayKst()}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    });

    // 1분마다 목록 갱신 (배차 입력 중이면 상세는 건드리지 않음)
    setInterval(() => {
        if (document.visibilityState !== 'visible' || $('[data-app]').hidden) return;
        load();
        if (detailRef && !dirty) loadDetail();
    }, 60000);

    if (!email || !token) {
        showLinkForm('');
    } else {
        const initial = window.location.hash.slice(1);
        if (VIEWS[initial]) state.view = initial;
        load();
    }
})();
