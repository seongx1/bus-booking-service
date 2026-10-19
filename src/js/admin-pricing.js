/**
 * 관리센터 > 표준 요금 (admin.html#pricing)
 * 차종별로 하루 기본요금 · 편도 기본요금 · km당 요금 세 가지만 입력합니다.
 *   하루 대절 = 하루 기본요금
 *   공항 픽업·샌딩 · 1회 이동(셔틀) = 편도 기본요금 + 운행 거리(km) × km당 요금, 왕복은 편도 2번
 * 할증: 주말·공휴일 % (요일 선택 + 한국 공휴일 자동) · 준성수기/성수기/극성수기 % (단계별 기간 목록).
 *       시즌 할증을 먼저 곱하고 주말·공휴일이면 한 번 더 곱함
 */
(function () {
    'use strict';

    const SAMPLE_KM = 60; // 예시 열: 인천공항 ↔ 서울 시내 정도
    const DAYS = [[1, '월'], [2, '화'], [3, '수'], [4, '목'], [5, '금'], [6, '토'], [7, '일']];
    const COLS = [['day', '하루 기본요금', '하루 대절'], ['one_way', '편도 기본요금', '공항·1회 이동'], ['per_km', 'km당 요금', '편도 거리에 곱함']];
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const won = n => '₩' + Number(n || 0).toLocaleString('ko-KR');

    async function api(method, body, action) {
        const res = await fetch('admin-api.php' + (method === 'GET' ? '?action=' + action : ''), method === 'GET' ? { credentials: 'same-origin' } : {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action }, body))
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) throw Object.assign(new Error(data.error || res.status), { status: res.status, data });
        return data;
    }

    function mount(root, options) {
        const opts = options || {};
        let state = null; // { pricing, names, saved, saved_at, holidays }
        let dirty = false;

        // 편도 예시 금액 (서버 one_way_price 와 같은 계산: 부가세 더하고 요금표 올림 단위로 올림)
        const vat = () => 1 + (state.pricing.vat_percent ?? 10) / 100;
        const sample = (oneWay, perKm) => Math.ceil(Math.round((Number(oneWay) + SAMPLE_KM * Number(perKm)) * vat()) / state.pricing.round_to) * state.pricing.round_to;

        // 앞으로 1년 공휴일 (자동으로 받아온 목록 확인용)
        function holidayList() {
            const days = Object.entries(state.holidays);
            if (!days.length) return '';
            const wd = ['일', '월', '화', '수', '목', '금', '토'];
            return `<details class="pr-holidays"><summary>앞으로 1년 공휴일 ${days.length}일 보기 (자동 반영)</summary><ul>${days.map(([d, n]) =>
                `<li><span>${esc(d.slice(5).replace('-', '/'))} (${wd[new Date(d + 'T00:00:00Z').getUTCDay()]})</span> ${esc(n)}</li>`).join('')}</ul></details>`;
        }

        function render() {
            const p = state.pricing;
            const sur = p.surcharge;
            root.innerHTML = `
            <div class="ad-page-header">
                <div>
                    <h1 class="ad-page-title">표준 요금</h1>
                    <p class="ad-page-sub">고객이 견적 폼에서 바로 보는 가격의 기준입니다. <strong>부가세 별도</strong>(유류비·톨비·주차비·기사 포함), 차량 1대 기준으로 입력하세요. 고객 화면과 결제 금액에는 부가세 ${esc(state.pricing.vat_percent ?? 10)}%가 더해집니다.
                    ${state.saved ? `마지막 저장: ${esc(state.saved_at)}` : '<strong class="pr-warn">아직 저장한 적 없음 (예시 숫자로 동작 중)</strong>'}</p>
                </div>
                <div class="ad-actions">
                    <span class="pr-dirty" data-dirty hidden>저장하지 않은 변경 있음</span>
                    ${state.canEdit ? `<button type="button" class="ad-btn" data-reload>되돌리기</button>
                    <button type="button" class="ad-btn ad-btn-primary" data-save>저장</button>` : '<span class="ad-muted">보기 전용 (요금 수정 권한 없음)</span>'}
                </div>
            </div>
            <p class="pr-error" data-error hidden></p>

            <section class="ad-card pr-card">
                <p class="pr-formula">
                    <span><strong>하루 대절</strong> = 하루 기본요금</span>
                    <span><strong>공항 픽업·샌딩 · 1회 이동(셔틀)</strong> = 편도 기본요금 + 운행 거리(km) × km당 요금 <small>(왕복은 편도 2번)</small></span>
                    <span><strong>고객 결제 금액</strong> = 위 금액 × 할증 × 부가세 ${esc(state.pricing.vat_percent ?? 10)}% <small>(천 원 단위 올림)</small></span>
                </p>
                <div class="pr-scroll"><table class="pr-table">
                    <thead><tr><th>차종</th>${COLS.map(([, label, sub]) => `<th>${label}<small>${sub}</small></th>`).join('')}<th>예시: 편도 ${SAMPLE_KM}km<small>고객 결제 금액 (부가세 포함)</small></th></tr></thead>
                    <tbody>${p.vehicles_order.map(v => `<tr data-vehicle="${v}">
                        <th>${esc(state.names[v])}</th>
                        ${COLS.map(([k]) => `<td><input type="number" class="pr-in" data-rate="${v}.${k}" value="${esc(p.rates[v][k])}" min="0" step="${k === 'per_km' ? 100 : 10000}" inputmode="numeric"> 원</td>`).join('')}
                        <td class="pr-sample" data-sample="${v}">${won(sample(p.rates[v].one_way, p.rates[v].per_km))}</td>
                    </tr>`).join('')}</tbody>
                </table></div>
                <p class="ad-muted pr-note">위 금액은 평일·비수기 기준입니다. 주말·공휴일·성수기는 아래 할증이 붙습니다. 출발 ${p.min_days_ahead}일 이내이거나 차량 ${p.max_vehicles + 1}대 이상, 제주 ↔ 육지, 여러 날 일정은 표준가 대신 견적 요청으로 받습니다.</p>
            </section>

            <section class="ad-card pr-card">
                <h2>할증 <small>운행 날짜 기준 · 시즌 할증을 먼저 붙이고, 주말·공휴일이면 그 금액에 한 번 더 (예: 10만 → 성수기 20% 12만 → 주말 10% 13만 2천)</small></h2>
                <div class="pr-row">
                    <span class="pr-label">주말·공휴일 할증</span>
                    <input type="number" class="pr-in pr-pct" data-sur="weekend_percent" value="${esc(sur.weekend_percent)}" min="0" max="300"> %
                    <span class="pr-sep">주말 요일</span>
                    ${DAYS.map(([d, n]) => `<label class="pr-check"><input type="checkbox" data-weekend="${d}" ${sur.weekend_days.includes(d) ? 'checked' : ''}> ${n}</label>`).join('')}
                    <label class="pr-check pr-sep"><input type="checkbox" data-holidays ${sur.holidays ? 'checked' : ''}> 한국 공휴일 자동 포함 (대체공휴일·선거일 포함)</label>
                </div>
                ${holidayList()}
                <div class="pr-seasons">${sur.seasons.map(season => `
                    <div class="pr-season" data-season="${season.key}">
                        <div class="pr-row">
                            <span class="pr-label">${esc(season.name)} 할증</span>
                            <input type="number" class="pr-in pr-pct" data-season-pct="${season.key}" value="${esc(season.percent)}" min="0" max="300"> %
                        </div>
                        ${season.periods.map((r, i) => `<div class="pr-period">
                            <input type="date" class="pr-in" data-period="${season.key}.${i}.from" value="${esc(r.from)}"> ~
                            <input type="date" class="pr-in" data-period="${season.key}.${i}.to" value="${esc(r.to)}">
                            <button type="button" class="pr-del" data-del-period="${season.key}.${i}" aria-label="기간 삭제">✕</button>
                        </div>`).join('') || '<p class="pr-empty">등록된 기간 없음</p>'}
                        <button type="button" class="ad-btn" data-add-period="${season.key}">+ 기간 추가</button>
                    </div>`).join('')}
                </div>
                <p class="ad-muted pr-note">시즌 기간이 서로 겹치는 날은 높은 단계(극성수기 &gt; 성수기 &gt; 준성수기)가 적용됩니다.</p>
            </section>`;
            markDirty(dirty);
        }

        function collect() {
            const p = JSON.parse(JSON.stringify(state.pricing));
            root.querySelectorAll('[data-rate]').forEach(el => {
                const [v, k] = el.dataset.rate.split('.');
                p.rates[v][k] = el.value === '' ? null : Number(el.value);
            });
            root.querySelectorAll('[data-sur]').forEach(el => { p.surcharge[el.dataset.sur] = el.value === '' ? null : Number(el.value); });
            p.surcharge.weekend_days = [...root.querySelectorAll('[data-weekend]:checked')].map(el => Number(el.dataset.weekend));
            p.surcharge.holidays = !!root.querySelector('[data-holidays]:checked');
            const season = key => p.surcharge.seasons.find(x => x.key === key);
            root.querySelectorAll('[data-season-pct]').forEach(el => { season(el.dataset.seasonPct).percent = el.value === '' ? null : Number(el.value); });
            root.querySelectorAll('[data-period]').forEach(el => {
                const [key, i, k] = el.dataset.period.split('.');
                season(key).periods[Number(i)][k] = el.value;
            });
            return p;
        }

        function markDirty(on) {
            dirty = on;
            const el = root.querySelector('[data-dirty]');
            if (el) el.hidden = !on;
        }

        function showError(message) {
            const el = root.querySelector('[data-error]');
            el.textContent = message;
            el.hidden = !message;
        }

        async function load() {
            root.innerHTML = '<div class="ad-card"><p class="ad-muted">불러오는 중...</p></div>';
            try {
                const data = await api('GET', null, 'pricing');
                state = { pricing: data.pricing, names: data.vehicle_names, saved: data.saved, saved_at: data.saved_at, holidays: data.holidays || {}, canEdit: data.can_edit !== false };
                markDirty(false);
                render();
            } catch (err) {
                if (err.status === 401 && opts.onLoginRequired) opts.onLoginRequired();
                else root.innerHTML = '<div class="ad-card"><p class="pr-error">요금표를 불러오지 못했습니다.</p></div>';
            }
        }

        root.addEventListener('input', e => {
            markDirty(true);
            const row = e.target.closest('[data-vehicle]');
            if (row) {
                const v = row.dataset.vehicle;
                const val = k => root.querySelector(`[data-rate="${v}.${k}"]`).value;
                root.querySelector(`[data-sample="${v}"]`).textContent = won(sample(val('one_way'), val('per_km')));
            }
        });
        root.addEventListener('click', async e => {
            const add = e.target.closest('[data-add-period]');
            const del = e.target.closest('[data-del-period]');
            if (add || del) {
                state.pricing = collect();
                if (add) {
                    state.pricing.surcharge.seasons.find(x => x.key === add.dataset.addPeriod).periods.push({ from: '', to: '' });
                } else {
                    const [key, i] = del.dataset.delPeriod.split('.');
                    state.pricing.surcharge.seasons.find(x => x.key === key).periods.splice(Number(i), 1);
                }
                markDirty(true);
                render();
            } else if (e.target.closest('[data-reload]')) {
                if (!dirty || window.confirm('저장하지 않은 변경을 버리고 마지막 저장본으로 되돌릴까요?')) load();
            } else if (e.target.closest('[data-save]')) {
                const btn = e.target.closest('[data-save]');
                btn.disabled = true;
                showError('');
                try {
                    await api('POST', { pricing: collect() }, 'pricing_save');
                    if (opts.toast) opts.toast('표준 요금을 저장했습니다. 고객 화면에 바로 적용됩니다.');
                    await load();
                } catch (err) {
                    if (err.status === 401) showError('로그인이 만료됐습니다. 다시 로그인해 주세요.');
                    else if (err.status === 422) {
                        const names = [...new Set((err.data.fields || []).map(f => {
                            const seasonName = key => ({ shoulder: '준성수기', peak: '성수기', super: '극성수기' })[key] || key;
                            if (f === 'weekend_percent') return '주말·공휴일 할증 (0~300%)';
                            if (f.startsWith('season_pct_')) return `${seasonName(f.slice(11))} 할증 (0~300%)`;
                            if (f.startsWith('season_period_')) {
                                const [, , key, i] = f.split('_');
                                return `${seasonName(key)} ${Number(i) + 1}번째 기간 (시작일 ≤ 종료일)`;
                            }
                            return (state.names[f.split('_').pop()] || f) + ' 금액';
                        }))];
                        showError('입력을 확인해 주세요: ' + names.join(', '));
                    } else showError('저장하지 못했습니다. 다시 시도해 주세요.');
                } finally {
                    btn.disabled = false;
                }
            }
        });

        // 저장하지 않고 창을 닫으면 경고
        window.addEventListener('beforeunload', e => {
            if (dirty && root.isConnected && !root.closest('[hidden]')) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        load();
        return { reload: load, isDirty: () => dirty };
    }

    window.KBCPricing = { mount };
})();
