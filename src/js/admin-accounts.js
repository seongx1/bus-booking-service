/**
 * 관리센터의 계정 화면들 (admin.html#admins · #roles · #audit · #me)
 * admin-dashboard.js 가 window.KBCAccounts.mount(root, 화면이름, { toast, me, onLoginRequired }) 로 열고 reload() 로 새로고침합니다.
 *   admins : 관리자 목록 · 초대 · 이름/이메일/역할/상태 수정 · 초대 메일 재발송/비밀번호 재설정 메일
 *   roles  : 역할(권한 묶음) 목록 · 권한 체크박스로 만들고 고치기 · 삭제 (최고관리자 역할은 고정)
 *   audit  : 작업 기록 (누가 언제 무엇을)
 *   me     : 내 정보 · 권한 · 비밀번호 변경
 */
(function () {
    'use strict';

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const STATUS = { active: ['활성', 'success'], invited: ['초대 대기', 'warning'], disabled: ['비활성', 'neutral'] };
    const ERRORS = {
        'Duplicate': '이미 쓰고 있는 값입니다',
        'Last owner': '활성 최고관리자가 한 명은 남아 있어야 합니다.',
        'Cannot disable yourself': '자기 계정은 비활성화할 수 없습니다.',
        'System role': '최고관리자 역할은 고칠 수 없습니다.',
        'Role in use': '이 역할을 가진 관리자가 있어 삭제할 수 없습니다. 먼저 관리자들의 역할을 바꿔 주세요.',
        'Forbidden': '이 작업을 할 권한이 없습니다.'
    };
    const FIELDS = { login_id: '아이디(영문 소문자·숫자·. _ - 3~30자)', email: '이메일', name: '이름', role_ids: '역할(하나 이상)', password: '비밀번호(10자 이상)', current: '현재 비밀번호' };
    const ACTIONS = {
        login: '로그인', login_failed: '로그인 실패', logout: '로그아웃',
        'account.setup': '최고관리자 만듦', 'account.invite': '관리자 초대', 'account.invite_accept': '초대 수락',
        'account.invite_resend': '초대 메일 다시 보냄', 'account.update': '계정 수정', 'account.password_change': '비밀번호 변경',
        'account.password_reset': '비밀번호 재설정', 'account.password_reset_request': '비밀번호 찾기 요청', 'account.password_reset_send': '재설정 메일 보냄',
        'role.create': '역할 만듦', 'role.update': '역할 수정', 'role.delete': '역할 삭제',
        'pricing.save': '표준 요금 저장', 'offer.send': '고객 견적 발송', 'quote.status': '단계 변경', 'quote.assign': '담당자 배정',
        'quote.decide': '표준가 예약 거절', 'quote.accept_on_behalf': '메일 수락 기록', 'payment.refund': '환불'
    };
    const DETAIL_KEYS = { name: '이름', email: '이메일', status: '상태', roles: '역할', login_id: '아이디', role: '역할', added: '권한 추가', removed: '권한 제거',
        price: '고객가', operator: '업체', operator_price: '업체가', reason: '사유', amount: '금액', refunded: '환불액', assignee: '담당', mail: '메일', decision: '결정', order_id: '주문번호' };
    const STATUS_TEXT = { active: '활성', invited: '초대 대기', disabled: '비활성', sent: '보냄', failed: '실패', off: '메일 미설정' };

    function errorText(err) {
        const data = err.data || {};
        if (data.fields && data.fields.length) {
            return (data.error === 'Duplicate' ? '이미 쓰고 있는 ' : '확인해 주세요: ') + data.fields.map(f => FIELDS[f] || f).join(', ');
        }
        return ERRORS[data.error] || (err.status === 409 && data.error === 'Database not configured' ? '데이터베이스가 설정되지 않았습니다.' : '처리하지 못했습니다. 잠시 후 다시 시도하세요.');
    }

    function mount(root, view, opts) {
        const ui = { roles: [], perms: [], admins: [], openId: null, inviteOpen: false, page: 1, q: '' };

        async function api(method, body, query) {
            const res = await fetch('admin-api.php' + (method === 'GET' ? '?' + query : ''), method === 'GET' ? { credentials: 'same-origin' } : {
                method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
            });
            const data = await res.json().catch(() => ({}));
            if (res.status === 401) {
                if (opts.onLoginRequired) opts.onLoginRequired();
                throw Object.assign(new Error('login'), { status: 401, data });
            }
            if (!res.ok || !data.success) throw Object.assign(new Error(data.error || res.status), { status: res.status, data });
            return data;
        }

        const header = (title, sub, actions) => `
            <div class="ad-page-header">
                <div><h1 class="ad-page-title">${esc(title)}</h1><p class="ad-page-sub">${sub}</p></div>
                <div class="ad-actions">${actions || ''}</div>
            </div>`;

        function roleChecks(selected, name) {
            return ui.roles.map(r => `<label class="ac-check"><input type="checkbox" name="${name}" value="${r.id}" ${selected.includes(r.id) ? 'checked' : ''}>
                ${esc(r.name)}${r.is_system ? ' <span class="ad-badge danger">전체 권한</span>' : ''}</label>`).join('');
        }

        // 메일이 안 갔을 때: 링크를 직접 전달할 수 있게 보여줌
        function linkNotice(res, what) {
            if (res.mail === 'sent') return `✅ ${what} 메일을 보냈습니다.`;
            return `⚠️ 메일이 가지 않았습니다 (메일 설정 확인). 아래 링크를 직접 전달하세요: ${res.link}`;
        }

        // ---------- 관리자 계정 ----------
        function renderAdmins(notice) {
            const me = opts.me();
            const rows = ui.admins.map(a => {
                const [label, badge] = STATUS[a.status];
                const roleNames = a.role_ids.map(id => (ui.roles.find(r => r.id === id) || {}).name).filter(Boolean);
                const open = ui.openId === a.id;
                return `<tr>
                    <td><span class="ad-strong">${esc(a.name)}${a.id === me.id ? ' <span class="ad-badge info">나</span>' : ''}</span><span class="ad-muted">${esc(a.login_id)}</span></td>
                    <td>${esc(a.email)}</td>
                    <td>${roleNames.map(n => `<span class="ad-badge neutral">${esc(n)}</span>`).join(' ')}</td>
                    <td><span class="ad-badge ${badge}">${label}</span></td>
                    <td><span class="ad-muted">${esc(a.last_login_at || '없음')}</span><span class="ad-muted">만듦 ${esc(a.created_at)}${a.created_by ? ' · ' + esc(a.created_by) : ''}</span></td>
                    <td><div class="ad-row-actions">
                        <button type="button" class="ad-btn ad-btn-sm" data-edit="${a.id}">${open ? '닫기' : '수정'}</button>
                        ${a.status !== 'disabled' ? `<button type="button" class="ad-btn ad-btn-sm" data-send-link="${a.id}">${a.status === 'invited' ? '초대 메일 다시' : '재설정 메일'}</button>` : ''}
                    </div></td>
                </tr>
                ${open ? `<tr class="ac-edit-row"><td colspan="6">
                    <form class="ac-form" data-update="${a.id}">
                        <div class="ac-grid">
                            <label>이름<input type="text" name="name" value="${esc(a.name)}" required maxlength="50"></label>
                            <label>이메일<input type="email" name="email" value="${esc(a.email)}" required></label>
                            <label>상태<select name="status" ${a.status === 'invited' ? 'disabled' : ''}>
                                ${a.status === 'invited' ? '<option value="invited">초대 대기 (본인이 비밀번호를 정하면 활성)</option>' : ''}
                                <option value="active" ${a.status === 'active' ? 'selected' : ''}>활성</option>
                                <option value="disabled" ${a.status === 'disabled' ? 'selected' : ''}>비활성 (로그인 막음)</option>
                            </select></label>
                        </div>
                        <div class="ac-checks"><span class="ac-label">역할 (여러 개면 권한을 합침)</span>${roleChecks(a.role_ids, 'role_ids')}</div>
                        <div class="ac-form-actions"><button type="submit" class="ad-btn ad-btn-primary">저장</button></div>
                    </form>
                </td></tr>` : ''}`;
            }).join('');

            root.innerHTML = header('관리자 계정', '관리자를 초대하면 초대 메일의 링크에서 본인이 비밀번호를 정합니다. 권한은 역할로 줍니다 (역할·권한 메뉴).',
                `<button type="button" class="ad-btn ad-btn-primary" data-invite-toggle>${ui.inviteOpen ? '초대 닫기' : '+ 관리자 초대'}</button>`) + `
                ${notice ? `<p class="ac-notice ${notice.startsWith('✅') ? 'ok' : ''}">${esc(notice)}</p>` : ''}
                ${ui.inviteOpen ? `<form class="ad-card ac-form ac-card" data-invite>
                    <p class="ac-card-title">관리자 초대</p>
                    <div class="ac-grid">
                        <label>아이디 <small>로그인할 때 씀 · 영문 소문자·숫자 3~30자</small><input type="text" name="login_id" required pattern="[a-z0-9._\\-]{3,30}" autocapitalize="off"></label>
                        <label>이름<input type="text" name="name" required maxlength="50"></label>
                        <label>이메일 <small>초대 링크가 이 주소로 갑니다</small><input type="email" name="email" required></label>
                    </div>
                    <div class="ac-checks"><span class="ac-label">역할</span>${roleChecks([], 'role_ids')}</div>
                    <div class="ac-form-actions"><button type="submit" class="ad-btn ad-btn-primary">초대 메일 보내기</button></div>
                </form>` : ''}
                <div class="ad-card"><div class="ad-table-wrap"><table class="ad-table">
                    <thead><tr><th>이름 · 아이디</th><th>이메일</th><th>역할</th><th>상태</th><th>마지막 로그인</th><th></th></tr></thead>
                    <tbody>${rows || '<tr><td colspan="6" class="ad-empty">관리자가 없습니다.</td></tr>'}</tbody>
                </table></div></div>`;
        }

        function formRoles(form) {
            return [...form.querySelectorAll('input[name="role_ids"]:checked')].map(i => Number(i.value));
        }

        async function loadAdmins(notice) {
            const data = await api('GET', null, 'action=admins');
            ui.admins = data.admins;
            ui.roles = data.roles;
            renderAdmins(notice);
        }

        function bindAdmins() {
            root.addEventListener('click', async e => {
                if (e.target.closest('[data-invite-toggle]')) {
                    ui.inviteOpen = !ui.inviteOpen;
                    return renderAdmins();
                }
                const edit = e.target.closest('[data-edit]');
                if (edit) {
                    ui.openId = ui.openId === Number(edit.dataset.edit) ? null : Number(edit.dataset.edit);
                    return renderAdmins();
                }
                const send = e.target.closest('[data-send-link]');
                if (send) {
                    send.disabled = true;
                    try {
                        const res = await api('POST', { action: 'admin_send_link', id: Number(send.dataset.sendLink) });
                        renderAdmins(linkNotice(res, res.purpose === 'invite' ? '초대' : '비밀번호 재설정'));
                    } catch (err) {
                        renderAdmins('⚠️ ' + errorText(err));
                    }
                }
            });
            root.addEventListener('submit', async e => {
                e.preventDefault();
                const form = e.target;
                const button = form.querySelector('button[type="submit"]');
                button.disabled = true;
                try {
                    if (form.matches('[data-invite]')) {
                        const res = await api('POST', { action: 'admin_invite', login_id: form.elements.login_id.value.trim().toLowerCase(),
                            name: form.elements.name.value, email: form.elements.email.value, role_ids: formRoles(form) });
                        ui.inviteOpen = false;
                        await loadAdmins(linkNotice(res, '초대'));
                    } else if (form.matches('[data-update]')) {
                        await api('POST', { action: 'admin_update', id: Number(form.dataset.update), name: form.elements.name.value,
                            email: form.elements.email.value, status: form.elements.status.value, role_ids: formRoles(form) });
                        ui.openId = null;
                        await loadAdmins('✅ 저장했습니다. 바뀐 권한은 그 관리자의 다음 동작부터 적용됩니다.');
                    } else if (form.matches('[data-role]')) {
                        await saveRole(form);
                    } else if (form.matches('[data-password]')) {
                        await changePassword(form);
                    } else if (form.matches('[data-audit-search]')) {
                        ui.q = form.elements.q.value;
                        ui.page = 1;
                        await loadAudit();
                    }
                } catch (err) {
                    if (err.message === 'login') return;
                    button.disabled = false;
                    showError(form, errorText(err));
                }
            });
        }

        function showError(form, text) {
            let el = form.querySelector('.ac-error');
            if (!el) {
                el = document.createElement('p');
                el.className = 'ac-error';
                form.prepend(el);
            }
            el.textContent = '⚠️ ' + text;
        }

        // ---------- 역할·권한 ----------
        function renderRoles(notice) {
            const groups = [];
            ui.perms.forEach(p => {
                let g = groups.find(x => x.name === p.grp);
                if (!g) groups.push(g = { name: p.grp, perms: [] });
                g.perms.push(p);
            });
            const card = r => {
                const system = r && r.is_system;
                const has = key => system || (r && r.permissions.includes(key));
                return `<form class="ad-card ac-form ac-card" data-role="${r ? r.id : ''}">
                    <div class="ac-role-head">
                        ${system ? `<p class="ac-card-title">${esc(r.name)} <span class="ad-badge danger">고정 · 모든 권한</span></p>`
                            : `<label class="ac-role-name">역할 이름<input type="text" name="name" value="${esc(r ? r.name : '')}" required maxlength="40" placeholder="예: 회계, 상담 보조"></label>`}
                        <span class="ad-muted">${r ? `이 역할을 가진 관리자 ${r.members}명` : '새 역할'}</span>
                    </div>
                    ${system ? `<p class="ad-muted">모든 권한을 가진 고정 역할이라 고치거나 지울 수 없습니다. 새 기능이 생기면 권한이 자동으로 더해집니다.</p>`
                        : `<label>설명 <small>선택</small><input type="text" name="description" value="${esc(r && r.description ? r.description : '')}" maxlength="200"></label>`}
                    <div class="ac-perm-groups">${groups.map(g => `<fieldset class="ac-perm-group" ${system ? 'disabled' : ''}>
                        <legend>${esc(g.name)}</legend>
                        ${g.perms.map(p => `<label class="ac-check"><input type="checkbox" name="permissions" value="${esc(p.key)}" ${has(p.key) ? 'checked' : ''}> ${esc(p.label)}</label>`).join('')}
                    </fieldset>`).join('')}</div>
                    ${system ? '' : `<div class="ac-form-actions">
                        ${r ? `<button type="button" class="ad-btn" data-role-delete="${r.id}">삭제</button>` : ''}
                        <button type="submit" class="ad-btn ad-btn-primary">${r ? '저장' : '역할 만들기'}</button>
                    </div>`}
                </form>`;
            };
            root.innerHTML = header('역할·권한', '역할은 권한 묶음입니다. 관리자에게 역할을 여러 개 주면 권한을 합칩니다. "모든 견적 보기"가 없으면 내게 배정된 견적만 보입니다.',
                `<button type="button" class="ad-btn ad-btn-primary" data-role-new>${ui.newRole ? '새 역할 닫기' : '+ 새 역할'}</button>`) + `
                ${notice ? `<p class="ac-notice ${notice.startsWith('✅') ? 'ok' : ''}">${esc(notice)}</p>` : ''}
                ${ui.newRole ? card(null) : ''}
                ${ui.roles.map(card).join('')}`;
        }

        async function loadRoles(notice) {
            const data = await api('GET', null, 'action=roles');
            ui.roles = data.roles;
            ui.perms = data.permissions;
            renderRoles(notice);
        }

        async function saveRole(form) {
            const id = form.dataset.role ? Number(form.dataset.role) : null;
            await api('POST', { action: 'role_save', id, name: form.elements.name.value, description: form.elements.description.value,
                permissions: [...form.querySelectorAll('input[name="permissions"]:checked')].map(i => i.value) });
            ui.newRole = false;
            await loadRoles('✅ 역할을 저장했습니다. 이 역할을 가진 관리자의 다음 동작부터 적용됩니다.');
        }

        function bindRoles() {
            root.addEventListener('click', async e => {
                if (e.target.closest('[data-role-new]')) {
                    ui.newRole = !ui.newRole;
                    return renderRoles();
                }
                const del = e.target.closest('[data-role-delete]');
                if (!del) return;
                // 두 번 눌러 확인
                if (!del.dataset.armed) {
                    del.dataset.armed = '1';
                    del.textContent = '한 번 더 누르면 삭제';
                    setTimeout(() => { if (del.isConnected) { delete del.dataset.armed; del.textContent = '삭제'; } }, 4000);
                    return;
                }
                try {
                    await api('POST', { action: 'role_delete', id: Number(del.dataset.roleDelete) });
                    await loadRoles('✅ 역할을 삭제했습니다.');
                } catch (err) {
                    if (err.message !== 'login') renderRoles('⚠️ ' + errorText(err));
                }
            });
        }

        // ---------- 작업 기록 ----------
        function fmt(v) {
            if (v === null || v === undefined || v === '') return '없음';
            if (Array.isArray(v)) return v.length ? v.join(', ') : '없음';
            if (typeof v === 'number') return v.toLocaleString('ko-KR');
            return STATUS_TEXT[v] || String(v);
        }

        function detailText(r) {
            const d = r.detail;
            if (!d) return '';
            return Object.keys(d).map(k => {
                const v = d[k];
                const label = DETAIL_KEYS[k] || k;
                // 수정·배정 기록은 [이전, 이후]
                if (Array.isArray(v) && v.length === 2 && /(update|assign)$/.test(r.action)) return `${label}: ${fmt(v[0])} → ${fmt(v[1])}`;
                return `${label}: ${fmt(v)}`;
            }).join(' · ');
        }

        function targetHtml(t) {
            if (!t) return '';
            const m = t.match(/^quote:(KBC-[\w-]+)$/);
            if (m) return `<a href="admin.html#ref=${esc(m[1])}">${esc(m[1])}</a>`;
            return esc(t.replace(/^account:/, '계정 #').replace(/^role:/, '역할 #').replace(/^login:/, '입력 아이디 '));
        }

        async function loadAudit() {
            const data = await api('GET', null, `action=audit&page=${ui.page}&q=${encodeURIComponent(ui.q)}`);
            const rows = data.rows.map(r => `<tr>
                <td><span class="ad-muted">${esc(r.at)}</span></td>
                <td>${r.account_name ? `<span class="ad-strong">${esc(r.account_name)}</span><span class="ad-muted">${esc(r.login_id || '')}</span>` : '<span class="ad-muted">—</span>'}</td>
                <td>${esc(ACTIONS[r.action] || r.action)}</td>
                <td>${targetHtml(r.target)}</td>
                <td class="ac-detail">${esc(detailText(r))}</td>
                <td><span class="ad-muted">${esc(r.ip || '')}</span></td>
            </tr>`).join('');
            root.innerHTML = header('작업 기록', '로그인, 계정·역할 변경, 견적 발송, 단계 변경, 환불, 요금 저장을 누가 언제 했는지 남깁니다.') + `
                <div class="ad-card">
                    <form class="ad-toolbar" data-audit-search>
                        <label class="ad-search">🔍<input type="search" name="q" value="${esc(ui.q)}" placeholder="작업, 접수번호, 내용으로 찾기"></label>
                        <button type="submit" class="ad-btn">찾기</button>
                    </form>
                    <div class="ad-table-wrap"><table class="ad-table">
                        <thead><tr><th>시각</th><th>사람</th><th>작업</th><th>대상</th><th>내용</th><th>IP</th></tr></thead>
                        <tbody>${rows || '<tr><td colspan="6" class="ad-empty">기록이 없습니다.</td></tr>'}</tbody>
                    </table></div>
                    <div class="ad-paging"><span>총 ${data.total}건</span><div class="ad-paging-btns">
                        <button type="button" class="ad-page-btn" data-audit-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''}>‹</button>
                        <button type="button" class="ad-page-btn active">${data.page} / ${data.pages}</button>
                        <button type="button" class="ad-page-btn" data-audit-page="${data.page + 1}" ${data.page >= data.pages ? 'disabled' : ''}>›</button>
                    </div></div>
                </div>`;
        }

        function bindAudit() {
            root.addEventListener('click', e => {
                const btn = e.target.closest('[data-audit-page]');
                if (btn && !btn.disabled) {
                    ui.page = Number(btn.dataset.auditPage);
                    loadAudit().catch(() => {});
                }
            });
        }

        // ---------- 내 정보 ----------
        function renderMe(notice) {
            const me = opts.me();
            const labels = me.perm_labels || {};
            root.innerHTML = header('내 정보', '비밀번호를 바꾸면 다른 기기의 로그인은 풀립니다.') + `
                ${notice ? `<p class="ac-notice ${notice.startsWith('✅') ? 'ok' : ''}">${esc(notice)}</p>` : ''}
                <div class="ad-card ac-card">
                    <dl class="ac-dl">
                        <dt>이름</dt><dd>${esc(me.name)}</dd>
                        <dt>아이디</dt><dd>${esc(me.login_id)}</dd>
                        <dt>이메일</dt><dd>${esc(me.email)}</dd>
                        <dt>역할</dt><dd>${esc((me.roles || []).join(', ') || '없음')}</dd>
                        <dt>권한</dt><dd>${(me.perms || []).map(p => `<span class="ad-badge neutral">${esc(labels[p] || p)}</span>`).join(' ')}</dd>
                    </dl>
                </div>
                <form class="ad-card ac-form ac-card" data-password>
                    <p class="ac-card-title">비밀번호 변경</p>
                    <div class="ac-grid">
                        <label>현재 비밀번호<input type="password" name="current" required autocomplete="current-password"></label>
                        <label>새 비밀번호 <small>10자 이상</small><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
                        <label>새 비밀번호 확인<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
                    </div>
                    <div class="ac-form-actions"><button type="submit" class="ad-btn ad-btn-primary">비밀번호 변경</button></div>
                </form>`;
        }

        async function changePassword(form) {
            if (form.elements.password.value !== form.elements.password2.value) {
                form.querySelector('button[type="submit"]').disabled = false;
                return showError(form, '두 새 비밀번호가 다릅니다.');
            }
            await api('POST', { action: 'password_change', current: form.elements.current.value, password: form.elements.password.value });
            renderMe('✅ 비밀번호를 바꿨습니다.');
        }

        // ---------- 시작 ----------
        const loaders = {
            admins: () => loadAdmins(),
            roles: () => loadRoles(),
            audit: () => loadAudit(),
            me: () => Promise.resolve(renderMe())
        };
        async function reload() {
            root.innerHTML = '<div class="ad-card"><p class="ad-muted">불러오는 중...</p></div>';
            try {
                await loaders[view]();
            } catch (err) {
                if (err.message === 'login') return;
                root.innerHTML = `<div class="ad-card"><p class="pr-error">${esc(err.status === 403 ? '이 화면을 볼 권한이 없습니다.' : errorText(err))}</p></div>`;
            }
        }
        bindAdmins(); // 제출 처리(submit)는 모든 화면 공통
        if (view === 'roles') bindRoles();
        if (view === 'audit') bindAudit();
        reload();
        return { reload };
    }

    window.KBCAccounts = { mount };
})();
