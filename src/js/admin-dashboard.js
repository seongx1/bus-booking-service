/**
 * 내부 관리자 페이지 (admin.html)
 * admin-api.php 로 로그인 후 전체 견적 요청을 불러와 필터·검색·정렬·CSV 내보내기.
 * 행을 누르면 해당 건의 상세(quote-admin.js)가 이 화면 안에 열립니다 (#ref=접수번호 로 링크 가능).
 * 로그인 카드: 로그인 / 첫 최고관리자 만들기 / 초대 수락·비밀번호 재설정(#invite=, #reset=) / 비밀번호 찾기.
 * 목록 대신 열리는 화면(#pricing · #admins · #roles · #audit · #me)은 showPanel() 로 바꿔 보여줍니다.
 */
(function () {
    'use strict';

    const PAGE_SIZE = 20;
    const STAGES = {
        new: { label: '업체 요청·회신 대기', badge: 'warning' },
        replied: { label: '고객 견적 작성 필요', badge: 'info' },
        quoted: { label: '견적 발송', badge: 'neutral' },
        accepted: { label: '고객 수락', badge: 'success' },
        booked: { label: '예약 확정', badge: 'success' },
        closed: { label: '종료', badge: 'neutral' }
    };
    const VIEWS = {
        mine: { title: '내 담당', match: r => !!state.me && r.assigned_id === state.me.id },
        all: { title: '전체 견적', match: () => true },
        month: { title: '이번 달 문의', match: r => r.received_at.slice(0, 7) === new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 7) },
        active: { title: '진행 중', match: r => !['booked', 'closed'].includes(r.stage) },
        needs_reply: { title: '답장 필요', match: r => r.needs_reply },
        booked: { title: '예약 확정', match: r => r.stage === 'booked' },
        closed: { title: '종료', match: r => r.stage === 'closed' }
    };
    const SUMMARY = [
        { key: 'month', label: '이번 달 문의', view: 'month' },
        { key: 'new', label: '업체 요청·회신 대기', stage: 'new' },
        { key: 'replied', label: '고객 견적 작성 필요', stage: 'replied' },
        { key: 'needs_reply', label: '답장 필요', view: 'needs_reply', alert: true },
        { key: 'accepted', label: '고객 수락', stage: 'accepted' },
        { key: 'booked', label: '예약 확정', view: 'booked' }
    ];

    const $ = sel => document.querySelector(sel);
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const state = { rows: [], stats: {}, view: 'all', stage: '', type: '', q: '', sort: 'received', page: 1, loadedAt: null, me: null, mode: '' };
    const PANELS = ['pricing', 'admins', 'roles', 'audit', 'me'];
    const can = perm => !!state.me && (state.me.perms.includes('*') || state.me.perms.includes(perm));
    let detail = null; // { ref, handle }

    async function api(method, body, action) {
        const res = await fetch('admin-api.php' + (method === 'GET' ? '?action=' + action : ''), method === 'GET'
            ? { credentials: 'same-origin' }
            : { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        const data = await res.json().catch(() => ({}));
        // 로그인·첫 설정 중 401 은 비밀번호 오류, 그 밖의 401 은 세션 만료
        if (res.status === 401 && action !== 'me' && !(body && ['login', 'setup', 'token_accept', 'forgot'].includes(body.action))) {
            showLogin('로그인이 만료됐습니다. 다시 로그인해 주세요.');
            throw new Error('login');
        }
        if (!res.ok || !data.success) throw Object.assign(new Error(data.error || res.status), { status: res.status });
        return data;
    }

    function toast(message) {
        const el = $('[data-toast]');
        el.textContent = message;
        el.hidden = false;
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => { el.hidden = true; }, 2200);
    }

    // ---------- 로그인 카드 (로그인 · 첫 설정 · 초대/재설정 · 비밀번호 찾기) ----------
    const authToken = { value: '', purpose: '' };

    function showAuth(which, opts) {
        const o = opts || {};
        $('[data-app]').hidden = true;
        $('[data-login]').hidden = false;
        document.querySelectorAll('[data-auth]').forEach(f => { f.hidden = f.dataset.auth !== which; });
        const err = $('[data-login-error]');
        err.hidden = !o.error;
        err.textContent = o.error || '';
        const ok = $('[data-login-ok]');
        ok.hidden = !o.ok;
        ok.textContent = o.ok || '';
        // 예전 방식(DB 없음)은 비밀번호만
        const legacy = state.mode === 'legacy';
        $('[data-login-id]').hidden = legacy;
        $('[data-login-id]').required = !legacy;
        $('[data-forgot-link]').hidden = legacy;
        $('[data-login-hint]').textContent = legacy ? '관리자 비밀번호를 입력하세요.' : '아이디(또는 이메일)와 비밀번호를 입력하세요.';
        const form = $(`[data-auth="${which}"]`);
        const first = form && form.querySelector('input:not([hidden])');
        if (first) first.focus();
    }
    const showLogin = message => showAuth('login', { error: message });

    const AUTH_ERRORS = {
        401: '아이디 또는 비밀번호가 맞지 않습니다.',
        429: '시도가 너무 많습니다. 10분 뒤에 다시 시도하세요.',
        403: '관리자 비밀번호가 설정되지 않았습니다. quote_config.php 를 확인하세요.',
        503: '데이터베이스에 연결하지 못했습니다. 잠시 후 다시 시도하세요.'
    };
    const FIELD_ERRORS = {
        login_id: '아이디는 영문 소문자·숫자·. _ - 3~30자로 정해 주세요.',
        email: '이메일 형식을 확인해 주세요.',
        name: '이름을 입력해 주세요.',
        password: '비밀번호는 10자 이상이어야 합니다.'
    };
    const fieldError = err => {
        const fields = (err.data && err.data.fields) || [];
        return fields.map(f => FIELD_ERRORS[f]).filter(Boolean).join(' ') || null;
    };

    function bindAuth(which, run) {
        const form = $(`[data-auth="${which}"]`);
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            try {
                await run(form);
            } catch (err) {
                if (err.message !== 'handled') showAuth(which, { error: fieldError(err) || AUTH_ERRORS[err.status] || '처리하지 못했습니다. 잠시 후 다시 시도하세요.' });
            } finally {
                button.disabled = false;
            }
        });
    }

    bindAuth('login', async form => {
        await api('POST', { action: 'login', login: form.elements.login.value, password: form.elements.password.value });
        form.reset();
        await enterApp();
    });

    bindAuth('setup', async form => {
        const body = Object.fromEntries(new FormData(form));
        try {
            await api('POST', Object.assign({ action: 'setup' }, body));
        } catch (err) {
            if (err.status === 401) { showAuth('setup', { error: '지금까지 쓰던 관리자 비밀번호가 맞지 않습니다.' }); throw new Error('handled'); }
            if (err.status === 409) { showAuth('login', { ok: '이미 최고관리자가 있습니다. 로그인하세요.' }); throw new Error('handled'); }
            throw err;
        }
        form.reset();
        await enterApp();
    });

    bindAuth('token', async form => {
        if (form.elements.password.value !== form.elements.password2.value) {
            showAuth('token', { error: '두 비밀번호가 다릅니다.' });
            throw new Error('handled');
        }
        try {
            await api('POST', { action: 'token_accept', token: authToken.value, password: form.elements.password.value });
        } catch (err) {
            if (err.status === 404) { showAuth('login', { error: '링크가 만료됐거나 이미 사용됐습니다. 관리자에게 다시 보내달라고 하거나 [비밀번호를 잊으셨나요?]를 이용하세요.' }); throw new Error('handled'); }
            throw err;
        }
        form.reset();
        history.replaceState(null, '', window.location.pathname);
        await enterApp();
        toast(authToken.purpose === 'invite' ? '비밀번호를 정했습니다. 환영합니다!' : '비밀번호를 바꿨습니다.');
    });

    bindAuth('forgot', async form => {
        await api('POST', { action: 'forgot', login: form.elements.login.value });
        form.reset();
        showAuth('login', { ok: '계정이 있으면 재설정 링크를 메일로 보냈습니다. 메일함을 확인하세요 (1시간 안에 사용).' });
    });

    document.querySelectorAll('[data-auth-go]').forEach(btn => btn.addEventListener('click', () => showAuth(btn.dataset.authGo)));

    $('[data-logout]').addEventListener('click', async () => {
        await api('POST', { action: 'logout' }).catch(() => {});
        state.me = null;
        showLogin();
    });

    /** 로그인 뒤: 내 계정·권한으로 메뉴를 맞추고 목록을 불러옴 */
    async function enterApp() {
        const me = await api('GET', null, 'me');
        state.mode = me.mode;
        state.me = me.account || { id: null, name: '관리자', perms: ['*'] };
        $('[data-login]').hidden = true;
        $('[data-app]').hidden = false;
        $('[data-me-name]').textContent = state.mode === 'db' ? state.me.name + ' 님' : '';
        $('[data-me-name]').hidden = state.mode !== 'db';
        $('[data-mine-item]').hidden = state.mode !== 'db';
        document.querySelectorAll('[data-perm]').forEach(el => { el.hidden = !can(el.dataset.perm); });
        document.querySelectorAll('[data-perm-group]').forEach(el => {
            el.hidden = state.mode !== 'db' || !el.dataset.permGroup.split(' ').some(can);
        });
        // 모든 견적 보기 권한이 없으면 처음 화면은 내 담당
        if (!can('quote.view_all') && state.view === 'all') state.view = 'mine';
        const panel = window.location.hash.slice(1);
        await load();
        if (PANELS.includes(panel)) showPanel(panel);
    }

    // ---------- 데이터 ----------
    async function load() {
        try {
            const data = await api('GET', null, 'list');
            state.rows = data.rows;
            state.stats = data.stats;
            state.loadedAt = new Date();
            render();
            const hashRef = window.location.hash.match(/^#ref=([\w-]+)/i);
            if (hashRef && !state.rows.some(r => r.ref === hashRef[1].toUpperCase())) toast('해당 접수번호를 찾을 수 없습니다: ' + hashRef[1]);
            // #ref=... 로 들어온 경우 해당 건을 바로 엽니다 (Slack 링크, 소문자도 허용)
            const m = window.location.hash.match(/^#ref=(kbc-[\w-]+)/i);
            if (m && (!detail || detail.ref !== m[1].toUpperCase())) openDetail(m[1].toUpperCase());
            return true;
        } catch (err) {
            if (err.message !== 'login') toast('불러오지 못했습니다. 잠시 후 다시 시도하세요.');
            return false;
        }
    }

    function filtered() {
        const q = state.q.trim().toLowerCase();
        const rows = state.rows.filter(r =>
            VIEWS[state.view].match(r)
            && (!state.stage || r.stage === state.stage)
            && (!state.type || r.type === state.type)
            && (!q || [r.ref, r.name, r.org, r.email, r.phone].join(' ').toLowerCase().includes(q)));
        const by = {
            received: (a, b) => b.received_at.localeCompare(a.received_at),
            activity: (a, b) => b.last_activity.localeCompare(a.last_activity),
            // 다가오는 이용일 순. 지난 일정과 이용일 없는 건은 뒤로
            trip: (a, b) => tripKey(a).localeCompare(tripKey(b))
        };
        return rows.sort(by[state.sort]);
    }

    function tripKey(r) {
        const today = new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 10);
        if (!r.trip_date) return '3';
        return (r.trip_date < today ? '2' : '1') + r.trip_date;
    }

    // ---------- 화면 ----------
    function render() {
        const rows = filtered();
        const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
        state.page = Math.min(state.page, pages);
        const pageRows = rows.slice((state.page - 1) * PAGE_SIZE, state.page * PAGE_SIZE);

        $('[data-title]').textContent = VIEWS[state.view].title + (state.stage ? ' · ' + STAGES[state.stage].label : '');
        $('[data-updated]').textContent = state.loadedAt ? `마지막 갱신 ${state.loadedAt.toLocaleTimeString('ko-KR')} · 1분마다 자동 갱신` : '';

        // 사이드바
        document.querySelectorAll('[data-view]').forEach(a => a.classList.toggle('active', a.dataset.view === state.view));
        document.querySelectorAll('[data-count]').forEach(el => {
            const n = state.rows.filter(VIEWS[el.dataset.count].match).length;
            el.textContent = n || '';
            el.hidden = !n;
        });

        // 요약 바
        $('[data-summary]').innerHTML = SUMMARY.map(s => {
            const value = state.stats[s.key] || 0;
            const active = s.stage ? state.stage === s.stage : (!state.stage && state.view === s.view && s.key !== 'month');
            return `<button type="button" class="${active ? 'active' : ''}" data-kpi="${s.key}">
                <span class="ad-summary-label">${esc(s.label)}</span>
                <span class="ad-summary-value ${s.alert && value ? 'alert' : ''}">${value}</span></button>`;
        }).join('');

        // 단계 탭 (현재 보기 안에서의 건수)
        const inView = state.rows.filter(VIEWS[state.view].match);
        $('[data-tabs]').innerHTML = [['', '전체', inView.length]].concat(Object.keys(STAGES).map(k => [k, STAGES[k].label, inView.filter(r => r.stage === k).length]))
            .filter(([k, , n]) => !k || n)
            .map(([k, label, n]) => `<button type="button" class="ad-tab ${state.stage === k ? 'active' : ''}" data-stage="${k}">${esc(label)}<span>${n}</span></button>`).join('');

        // 표
        $('[data-rows]').innerHTML = pageRows.length ? pageRows.map(rowHtml).join('')
            : `<tr><td colspan="9" class="ad-empty">${state.rows.length ? '조건에 맞는 견적이 없습니다.' : '아직 접수된 견적 요청이 없습니다.'}</td></tr>`;

        // 페이지
        const btns = [];
        btns.push(`<button type="button" class="ad-page-btn" data-page="${state.page - 1}" ${state.page === 1 ? 'disabled' : ''}>‹</button>`);
        for (let p = Math.max(1, state.page - 4); p <= Math.min(pages, state.page + 4); p++) {
            btns.push(`<button type="button" class="ad-page-btn ${p === state.page ? 'active' : ''}" data-page="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="ad-page-btn" data-page="${state.page + 1}" ${state.page === pages ? 'disabled' : ''}>›</button>`);
        $('[data-paging]').innerHTML = `<span>총 ${rows.length}건</span><div class="ad-paging-btns">${btns.join('')}</div>`;
    }

    /** 출발까지 남은 날 (한국 날짜 기준), 지난 일정은 null */
    function dday(date) {
        if (!date) return null;
        const today = new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 10);
        const diff = Math.round((Date.parse(date + 'T00:00:00Z') - Date.parse(today + 'T00:00:00Z')) / 86400000);
        return diff >= 0 ? diff : null;
    }

    function stageLabel(r) {
        if (r.stage !== 'new') return STAGES[r.stage].label;
        return r.operator_requests ? `업체 회신 대기 (${r.operator_requests}곳 요청)` : '업체 요청 전';
    }

    function rowHtml(r) {
        const stage = STAGES[r.stage];
        const left = dday(r.trip_date);
        const ddayHtml = left === null ? '' : `<span class="ad-dday ${left <= 7 ? 'soon' : ''}">${left === 0 ? 'D-Day' : 'D-' + left}</span>`;
        const tags = [];
        if (r.large) tags.push('<span class="ad-badge danger">대형</span>');
        if (r.missing.length) tags.push(`<span class="ad-badge warning" title="${esc(r.missing.join(', '))}">정보 ${r.missing.length}개 부족</span>`);
        if (r.same_customer > 1) tags.push(`<span class="ad-badge neutral">같은 고객 ${r.same_customer}건</span>`);
        return `<tr data-open data-ref="${esc(r.ref)}">
            <td><span class="ad-strong">${esc(r.received_at.slice(5))}</span><span class="ad-muted">${esc(r.ref)}</span></td>
            <td>${r.needs_reply ? '<span class="ad-dot" title="답장 필요"></span>' : ''}<span class="ad-strong">${esc(r.name)}</span>
                <span class="ad-muted">${esc([r.org, r.email].filter(Boolean).join(' · '))} · ${esc(r.lang)}</span></td>
            <td>${esc(r.type_label)}<span class="ad-muted">${esc(r.trip_date || '일정 원문 참고')}${ddayHtml}</span></td>
            <td>${r.pax ? esc(r.pax) + '명' : '—'}<span class="ad-muted">${esc(r.vehicle || '')}</span>${tags.length ? `<div>${tags.join('')}</div>` : ''}</td>
            <td class="num">${r.operators ? r.operators + '곳' : '<span class="ad-muted">없음</span>'}</td>
            <td class="num">${esc(r.offer || '—')}${r.offer_expired ? '<span class="ad-muted">만료</span>' : ''}</td>
            <td><span class="ad-badge ${stage.badge}">${esc(stageLabel(r))}</span>${r.assigned_name ? `<span class="ad-muted">담당 ${esc(r.assigned_name)}</span>` : ''}</td>
            <td><span class="ad-muted">${esc(r.last_activity)}</span></td>
            <td><div class="ad-row-actions">
                <button type="button" class="ad-btn ad-btn-sm" data-copy="${esc(r.customer_link)}" title="고객 견적 페이지 링크">고객 링크</button>
                <button type="button" class="ad-btn ad-btn-sm" data-copy="${esc(r.operator_link)}" title="업체 회신 폼 링크">업체 링크</button>
            </div></td>
        </tr>`;
    }

    // ---------- 목록 대신 열리는 화면 (#pricing · #admins · #roles · #audit · #me) ----------
    const mounted = {};
    function showPanel(name) {
        if (detail) closeDetail(true);
        $('[data-list]').hidden = true;
        document.querySelectorAll('[data-panel]').forEach(el => { el.hidden = el.dataset.panel !== name; });
        document.querySelectorAll('[data-view]').forEach(a => a.classList.remove('active'));
        document.querySelectorAll('[data-panel-link]').forEach(a => a.classList.toggle('active', a.dataset.panelLink === name));
        document.querySelector('[data-sidebar]').classList.remove('open');
        if (window.location.hash !== '#' + name) history.pushState(null, '', '#' + name);
        if (!mounted[name]) {
            const opts = { toast, me: () => state.me, onLoginRequired: () => showLogin('로그인이 만료됐습니다. 다시 로그인해 주세요.') };
            const el = $(`[data-panel="${name}"]`);
            mounted[name] = name === 'pricing' ? window.KBCPricing.mount(el, opts) : window.KBCAccounts.mount(el, name, opts);
        } else {
            mounted[name].reload();
        }
        window.scrollTo(0, 0);
    }

    const panelOpen = () => [...document.querySelectorAll('[data-panel]')].some(el => !el.hidden);
    function hidePanels() {
        document.querySelectorAll('[data-panel]').forEach(el => { el.hidden = true; });
        document.querySelectorAll('[data-panel-link]').forEach(a => a.classList.remove('active'));
    }

    // ---------- 견적 상세 (목록 화면 안에서) ----------
    function openDetail(ref) {
        const row = state.rows.find(r => r.ref === ref);
        if (!row) return;
        closeDetail(true);
        hidePanels();
        const token = row.admin_token;
        $('[data-list]').hidden = true;
        $('[data-detail]').hidden = false;
        $('[data-detail-title]').textContent = `${row.name} · ${row.ref}`;
        $('[data-detail-newtab]').href = 'admin.html#ref=' + ref;
        const root = $('[data-detail-root]');
        root.innerHTML = '';
        // 상세에서 견적·상태가 바뀌면 목록 숫자도 갱신 (상세 화면은 그대로 둠)
        const handle = window.KBCQuoteAdmin.mount(root, ref, token, {
            onChange: () => refreshListQuietly(),
            onLoginRequired: () => showLogin('로그인이 만료됐습니다. 다시 로그인해 주세요.')
        });
        detail = { ref, handle };
        if (window.location.hash !== '#ref=' + ref) history.pushState(null, '', '#ref=' + ref);
        window.scrollTo(0, 0);
    }

    function closeDetail(keepHash) {
        if (detail) detail.handle.destroy();
        detail = null;
        $('[data-detail]').hidden = true;
        $('[data-list]').hidden = false;
        $('[data-detail-root]').innerHTML = '';
        if (!keepHash) history.pushState(null, '', '#' + state.view);
        render();
    }

    let quietTimer = null;
    function refreshListQuietly() {
        clearTimeout(quietTimer);
        quietTimer = setTimeout(async () => {
            try {
                const data = await api('GET', null, 'list');
                state.rows = data.rows;
                state.stats = data.stats;
                state.loadedAt = new Date();
                if (!detail) render();
                else renderSidebarCounts();
            } catch (err) { /* 목록 갱신 실패는 조용히 무시 */ }
        }, 300);
    }

    function renderSidebarCounts() {
        document.querySelectorAll('[data-count]').forEach(el => {
            const n = state.rows.filter(VIEWS[el.dataset.count].match).length;
            el.textContent = n || '';
            el.hidden = !n;
        });
    }

    $('[data-back]').addEventListener('click', () => closeDetail());
    $('[data-detail-refresh]').addEventListener('click', () => { if (detail) detail.handle.reload(); });
    // 브라우저 뒤로가기·주소창 해시 변경으로 목록 ↔ 상세, 보기 이동
    function onHash() {
        const m = window.location.hash.match(/^#ref=(kbc-[\w-]+)/i);
        if (m) {
            if (!detail || detail.ref !== m[1].toUpperCase()) openDetail(m[1].toUpperCase());
            return;
        }
        const view = window.location.hash.slice(1);
        if (PANELS.includes(view)) {
            showPanel(view);
            return;
        }
        if (detail) closeDetail(true);
        if (panelOpen()) {
            hidePanels();
            $('[data-list]').hidden = false;
            render();
        }
        if (VIEWS[view] && view !== state.view) setView(view);
    }
    window.addEventListener('popstate', onHash);
    window.addEventListener('hashchange', onHash);

    // ---------- 동작 ----------
    function setView(view, stage) {
        if (detail) closeDetail(true);
        if (panelOpen()) {
            hidePanels();
            $('[data-list]').hidden = false;
        }
        state.view = view;
        state.stage = stage || '';
        state.page = 1;
        if (window.location.hash !== '#' + view) history.replaceState(null, '', '#' + view);
        document.querySelector('[data-sidebar]').classList.remove('open');
        render();
    }

    document.addEventListener('click', e => {
        const copy = e.target.closest('[data-copy]');
        if (copy) {
            e.stopPropagation();
            navigator.clipboard.writeText(copy.dataset.copy).then(() => toast('링크를 복사했습니다'));
            return;
        }
        const panelLink = e.target.closest('[data-panel-link]');
        if (panelLink) {
            e.preventDefault();
            showPanel(panelLink.dataset.panelLink);
            return;
        }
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

    $('[data-type]').addEventListener('change', e => { state.type = e.target.value; state.page = 1; render(); });
    $('[data-sort]').addEventListener('change', e => { state.sort = e.target.value; render(); });
    $('[data-search]').addEventListener('input', e => { state.q = e.target.value; state.page = 1; render(); });
    $('[data-refresh]').addEventListener('click', () => load().then(ok => { if (ok) toast('새로고침했습니다'); }));
    $('[data-menu-toggle]').addEventListener('click', () => document.querySelector('[data-sidebar]').classList.toggle('open'));

    // 지금 보이는 목록을 CSV 로 (엑셀에서 한글이 깨지지 않게 BOM 포함)
    $('[data-export]').addEventListener('click', () => {
        const rows = filtered();
        const head = ['접수번호', '접수일시', '상태', '유형', '이름', '단체', '이메일', '전화', '언어', '이용일', '인원', '추천 차량', '업체 회신', '고객 견적', '최근 활동'];
        // 엑셀이 수식으로 읽지 않게 = + - @ 로 시작하면 앞에 ' 를 붙임
        const cell = v => {
            let t = String(v == null ? '' : v);
            if (/^[=+\-@]/.test(t)) t = "'" + t;
            return `"${t.replace(/"/g, '""')}"`;
        };
        const lines = [head.map(cell).join(',')].concat(rows.map(r => [r.ref, r.received_at, STAGES[r.stage].label, r.type_label, r.name, r.org, r.email, r.phone,
            r.lang, r.trip_date, r.pax, r.vehicle, r.operators, r.offer, r.last_activity].map(cell).join(',')));
        const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `견적목록_${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
        toast(`${rows.length}건을 내려받았습니다`);
    });

    // 1분마다, 그리고 탭으로 돌아올 때 새로고침
    setInterval(() => { if (!$('[data-app]').hidden && document.visibilityState === 'visible') refreshListQuietly(); }, 60000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && !$('[data-app]').hidden) refreshListQuietly(); });

    // 시작: 초대·재설정 링크(#invite= / #reset=)면 비밀번호 정하기, 아니면 로그인 여부 확인
    (async function start() {
        const hash = window.location.hash.slice(1);
        if (VIEWS[hash]) state.view = hash;  // #ref=... 는 목록을 불러온 뒤 load() 에서 엽니다
        try {
            const me = await api('GET', null, 'me');
            state.mode = me.mode;
            const tokenMatch = hash.match(/^(invite|reset)=([\w-]+)$/);
            if (tokenMatch) {
                authToken.value = tokenMatch[2];
                try {
                    const info = await api('GET', null, 'token_info&token=' + encodeURIComponent(authToken.value));
                    authToken.purpose = info.purpose;
                    $('[data-token-hint]').textContent = info.purpose === 'invite'
                        ? `${info.name} 님, 관리센터에 초대됐습니다. 아이디는 ${info.login_id} 입니다. 쓸 비밀번호를 정해 주세요.`
                        : `${info.name} 님(${info.login_id}), 새 비밀번호를 정해 주세요.`;
                    return showAuth('token');
                } catch (err) {
                    history.replaceState(null, '', window.location.pathname);
                    return showAuth('login', { error: '링크가 만료됐거나 이미 사용됐습니다. 관리자에게 다시 보내달라고 하거나 [비밀번호를 잊으셨나요?]를 이용하세요.' });
                }
            }
            if (!me.enabled) return showLogin('관리자 비밀번호가 설정되지 않았습니다. quote_config.php 의 admin_password_hash 를 설정하세요.');
            if (me.setup_needed) {
                return me.setup_possible
                    ? showAuth('setup')
                    : showLogin('최고관리자를 만들려면 quote_config.php 에 admin_password_hash 를 먼저 설정해야 합니다.');
            }
            if (!me.logged_in) return showLogin();
            await enterApp();
        } catch (err) {
            if (err.message !== 'login') showLogin('서버에 연결할 수 없습니다.');
        }
    })();
})();
