/**
 * 업체 견적 회신 페이지 (operator-quote.html)
 * 링크의 ref·t 로 요청서를 불러오고, 정해진 양식의 견적을 operator-submit.php 로 전송합니다.
 */
(function () {
    'use strict';

    const params = new URLSearchParams(window.location.search);
    const ref = params.get('ref') || '';
    const token = params.get('t') || '';
    // 업체 페이지(partner.html)나 요청 메일에서 열면 업체 메일 주소가 함께 옴
    const partnerEmail = params.get('e') || '';
    const partnerToken = params.get('pt') || '';
    const SAVED_KEY = 'kbc-operator-contact';
    const $ = sel => document.querySelector(sel);
    const status = $('[data-status]');
    const form = document.getElementById('operatorForm');

    function setStatus(message, isError) {
        status.textContent = message;
        status.hidden = !message;
        status.classList.toggle('op-error', !!isError);
    }

    async function loadRequest() {
        if (!ref || !token) {
            setStatus('링크가 올바르지 않습니다. 받으신 링크 전체를 다시 열어주세요.', true);
            return;
        }
        try {
            const res = await fetch('operator-submit.php?ref=' + encodeURIComponent(ref) + '&t=' + encodeURIComponent(token));
            const data = await res.json();
            if (!res.ok || !data.success) {
                setStatus(res.status === 404 ? '요청을 찾을 수 없습니다. 담당자에게 문의해 주세요.' : '링크가 올바르지 않거나 만료되었습니다.', true);
                return;
            }
            $('[data-ref]').textContent = data.ref + (data.large ? ' · 대형 단체' : '');
            $('[data-sheet]').textContent = data.sheet;
            if (data.itinerary) {
                $('[data-itinerary]').textContent = data.itinerary;
                $('[data-itinerary-box]').hidden = false;
            }
            $('[data-request]').hidden = false;
            // 기사 식대·숙박은 여러 날 대절에서만 의미가 있음
            if (data.type_key && data.type_key !== 'multi') {
                form.querySelectorAll('[data-multi-only]').forEach(el => el.remove());
            }
            setStatus('');
            fillContact();
            form.hidden = false;
            refresh(); // 폼이 숨겨진 상태에서 비활성화된 칸을 다시 활성화
        } catch (err) {
            setStatus('요청 내용을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.', true);
        }
    }

    /** 회신 업체 칸: 지난번에 이 브라우저에서 보낸 값 + 링크의 메일 주소 */
    function fillContact() {
        let saved = {};
        try { saved = JSON.parse(localStorage.getItem(SAVED_KEY) || '{}') || {}; } catch (err) { saved = {}; }
        ['company', 'contact_name', 'contact_phone', 'contact_email'].forEach(name => {
            if (saved[name] && !form.elements[name].value) form.elements[name].value = saved[name];
        });
        if (partnerEmail) form.elements.contact_email.value = partnerEmail;
    }

    function rememberContact(fields) {
        try {
            localStorage.setItem(SAVED_KEY, JSON.stringify({ company: fields.company, contact_name: fields.contact_name, contact_phone: fields.contact_phone, contact_email: fields.contact_email }));
        } catch (err) { /* 저장 못 해도 회신은 정상 */ }
    }

    /** "1,250,000" / "125만" / "1억 2천만" → 원 (서버 parse_krw 와 같은 규칙, 못 읽으면 NaN) */
    function parseKrw(value) {
        const s = String(value).replace(/[,\s원₩]|krw/gi, '');
        if (!s) return NaN;
        if (/^\d+$/.test(s)) return Number(s);
        const m = s.match(/^(?:(\d+(?:\.\d+)?)억)?(?:(\d+(?:\.\d+)?)천)?(?:(\d+(?:\.\d+)?)백)?(?:(\d+(?:\.\d+)?)?(만))?(?:(\d+)천)?(\d+)?$/);
        if (!m) return NaN;
        const n = i => Number(m[i] || 0);
        const man = m[5] ? n(2) * 1000 + n(3) * 100 + n(4) : 0;
        const won = m[5] ? n(6) * 1000 + n(7) : n(2) * 1000 + n(3) * 100 + n(6) * 1000 + n(7);
        const total = Math.round(n(1) * 1e8 + man * 1e4 + won);
        return total > 0 ? total : NaN;
    }

    // 불가 선택 시 견적 입력칸을 숨기고 검증에서도 제외, 조건부면 메모(조건) 필수
    function refresh() {
        const availability = (form.querySelector('input[name="availability"]:checked') || {}).value;
        const unavailable = availability === 'unavailable';
        form.querySelectorAll('[data-when="quote"]').forEach(el => { el.hidden = unavailable; });
        form.querySelectorAll('[data-when="unavailable"]').forEach(el => { el.hidden = !unavailable; });
        form.querySelectorAll('input, select, textarea').forEach(c => { c.disabled = !!c.closest('[hidden]'); });
        const notes = form.elements.notes;
        notes.required = availability === 'partial';
        const notesLabel = $('[data-notes-label]');
        notesLabel.textContent = availability === 'partial' ? '조건' : unavailable ? '대안 (다른 날짜·차종이면 가능 등)' : '메모';
        notesLabel.classList.toggle('is-required', notes.required);
        if (notes.required) delete notesLabel.dataset.optional; else notesLabel.dataset.optional = '선택';
        const price = parseKrw(form.elements.total_price.value);
        const preview = $('[data-price-preview]');
        preview.textContent = form.elements.total_price.value === '' ? '' : (isNaN(price) ? '금액을 숫자로 적어주세요 (예: 1,250,000 또는 125만)' : '= ' + price.toLocaleString('ko-KR') + '원');
        preview.classList.toggle('op-hint-error', form.elements.total_price.value !== '' && isNaN(price));
    }

    const FIELD_LABELS = { company: '업체명', contact_name: '담당자', contact_phone: '연락처', availability: '배차 가능 여부', vehicle_type: '차종', vehicle_count: '대수', total_price: '총액', notes: '조건' };
    function showErrors(fields) {
        form.querySelectorAll('.op-invalid').forEach(el => el.classList.remove('op-invalid'));
        const box = $('[data-errors]');
        if (!fields || !fields.length) {
            box.hidden = true;
            return;
        }
        fields.forEach(name => {
            const el = form.elements[name];
            const target = el && (el.length && !el.tagName ? el[0].closest('.qf-checks') : el);
            if (target) target.classList.add('op-invalid');
        });
        box.textContent = '확인해 주세요: ' + fields.map(n => FIELD_LABELS[n] || n).join(', ');
        box.hidden = false;
        const first = form.querySelector('.op-invalid');
        if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    // 필수/선택 표시 (quote-form.js 와 같은 규칙)
    form.querySelectorAll('.form-group').forEach(group => {
        const label = group.querySelector('label');
        const control = group.querySelector('input:not([type="checkbox"]):not([type="radio"]), select, textarea');
        if (!label || !control) return;
        if (group.querySelector('[required]')) {
            label.classList.add('is-required');
        } else if (control.tagName !== 'SELECT') {
            label.dataset.optional = '선택';
        }
    });

    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);

    form.addEventListener('submit', async e => {
        e.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const fields = Object.fromEntries(new FormData(form));
        if (fields.total_price !== undefined) {
            const price = parseKrw(fields.total_price);
            if (isNaN(price)) return showErrors(['total_price']);
            // 0 이 빠지거나 더 붙은 오타 방지: 상식 범위를 벗어나면 한 번 더 누르게
            if ((price < 50000 || price > 100000000) && button.dataset.confirmPrice !== String(price)) {
                button.dataset.confirmPrice = String(price);
                button.textContent = `총액 ${price.toLocaleString('ko-KR')}원이 맞으면 한 번 더 누르세요`;
                return;
            }
            fields.total_price = String(price);
        }
        if (fields.overtime_rate) {
            const ot = parseKrw(fields.overtime_rate);
            if (!isNaN(ot)) fields.overtime_rate = String(ot);
        }
        showErrors([]);
        button.disabled = true;
        button.textContent = '보내는 중...';
        try {
            const res = await fetch('operator-submit.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ref, t: token, fields })
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                rememberContact(fields);
                const back = partnerEmail && partnerToken
                    ? `<p><a class="btn btn-primary" href="partner.html?e=${encodeURIComponent(partnerEmail)}&t=${encodeURIComponent(partnerToken)}">업체 페이지로 돌아가기</a></p>` : '';
                form.innerHTML = '<div class="qf-success"><div class="qf-success-icon">✅</div><h3>견적이 전달되었습니다</h3>' +
                    '<p>확인 후 연락드리겠습니다. 금액·조건을 바꾸려면 이 링크를 다시 열어 보내주시면 수정본으로 반영됩니다.</p>' + back + '</div>';
                return;
            }
            if (res.status === 422) {
                showErrors(data.fields || []);
            } else {
                const box = $('[data-errors]');
                box.textContent = res.status === 429 ? '요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.' : '전송에 실패했습니다. 잠시 후 다시 시도해 주세요.';
                box.hidden = false;
            }
        } catch (err) {
            const box = $('[data-errors]');
            box.textContent = '전송에 실패했습니다. 인터넷 연결을 확인하고 다시 시도해 주세요.';
            box.hidden = false;
        }
        delete button.dataset.confirmPrice;
        button.disabled = false;
        button.textContent = '견적 보내기';
    });

    refresh();
    loadRequest();
})();
