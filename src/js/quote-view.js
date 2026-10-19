/**
 * 고객 견적 페이지 (quote-view.html)
 * 메일의 링크(ref·t)로 접수 내용·견적·메시지를 불러오고, 코멘트와 "이 견적으로 진행"을 보냅니다.
 * 문구는 견적 요청 때 고객이 쓴 언어로 표시합니다.
 */
(function () {
    'use strict';

    const I18N = {
        en: {
            st_expired: 'Quote expired', err_expired: 'This quote has expired. Please send us a message for an updated quote.', contact: 'Need help? Email us at info@koreabuscharter.com', kst: 'KST',
            st_booked: 'Booking confirmed', st_closed: 'Closed',
            expired: 'This quote expired on {date}. Send us a message and we will update it.',
            decline: 'I no longer need this', decline_again: 'Tap again to close this request', closed: 'This request is closed. Send us a message if you need a new quote.', completed: 'Thank you for travelling with us! We hope to see you again — just send a message for your next trip.',
            booked: 'Your booking is confirmed. We will send the driver details before your trip.',
            sys_accepted: 'You confirmed this quote.', sys_declined: 'You closed this request.', sys_booked: 'Booking confirmed.', sys_closed: 'This request was closed.', sys_reopened: 'This request was reopened.',
            st_requested: 'Preparing your quote', st_quoted: 'Quote ready', st_accepted: 'Booking in progress',
            preparing: 'We are checking availability with our partner bus companies. We will email you as soon as your quote is ready.',
            offer: 'Your quote', total: 'Total price', vehicle: 'Vehicle', valid: 'Valid until',
            included: 'Included', extra: 'Not included', overtime: 'Extra hours: {x} per hour', terms: 'Payment & cancellation', note: 'Message from us',
            accept: 'Proceed with this quote', accept_again: 'Tap again to confirm',
            accepted: 'Thank you! We will contact you shortly with payment details.',
            request: 'Your request', itinerary: 'Your itinerary', ref: 'Reference',
            messages: 'Questions or changes', empty: 'Ask us anything about this quote: date, vehicle, price, pickup points...',
            msg_ph: 'Write a message', send: 'Send', sending: 'Sending...', you: 'You', staff: 'Korea Bus Charter', system_accepted: 'You confirmed this quote.',
            err: 'Something went wrong. Please try again.', bad_link: 'This link is invalid or has expired. Please use the link in your latest email.',
            usd_line: '≈ {x} at today\'s rate · charged in KRW', pay_book: 'Book now · Pay {x}', pay_deposit_book: 'Book now · Pay {x} deposit', pay_balance: 'Pay the remaining {x}', pay_note: 'Secure card payment by Toss Payments. Right after payment we confirm the bus with our partner. If we cannot, you get a full refund.', deposit_note: 'The remaining {x} is paid later.', pay_later: 'Prefer bank transfer or have questions? Accept now and pay later', paid_line: 'Paid {x}', receipt: 'Receipt', refunded: 'refunded {x}', due_line: 'Remaining: {x}', pay_pending: 'Your payment is being confirmed by the payment company. We will email you as soon as it is complete.', paid_full: 'Paid in full', paid_ok: 'Payment complete! We emailed your receipt and will send the booking confirmation shortly.', pay_cancel: 'Payment was cancelled. You can try again anytime.', pay_fail: 'The payment did not go through ({c}). Please try again or send us a message.', paying: 'Opening secure payment...', accepted_paid: 'Payment received. We are confirming the bus with our partner and will email your booking confirmation shortly.', sys_paid: 'Payment received', sys_refunded: 'Refund processed'
        },
        ko: {
            st_expired: '견적 만료', err_expired: '견적이 만료되었습니다. 메시지를 남겨주시면 새 견적을 보내드립니다.', contact: '도움이 필요하시면 info@koreabuscharter.com 으로 메일 주세요', kst: 'KST',
            st_booked: '예약 확정', st_closed: '종료',
            expired: '이 견적은 {date}에 만료되었습니다. 메시지를 남겨주시면 새로 안내해 드리겠습니다.',
            decline: '더 이상 필요하지 않아요', decline_again: '한 번 더 누르면 요청이 종료됩니다', closed: '종료된 요청입니다. 새 견적이 필요하시면 메시지를 남겨주세요.', completed: '이용해 주셔서 감사합니다! 다음 여행도 메시지 한 줄이면 다시 견적을 준비해 드립니다.',
            booked: '예약이 확정되었습니다. 출발 전에 기사 정보를 보내드리겠습니다.',
            sys_accepted: '이 견적으로 진행을 요청하셨습니다.', sys_declined: '요청을 종료하셨습니다.', sys_booked: '예약이 확정되었습니다.', sys_closed: '요청이 종료되었습니다.', sys_reopened: '요청이 다시 열렸습니다.',
            st_requested: '견적 준비 중', st_quoted: '견적 도착', st_accepted: '예약 진행 중',
            preparing: '협력 버스회사에 배차 가능 여부를 확인하고 있습니다. 견적이 준비되면 바로 메일로 알려드리겠습니다.',
            offer: '견적', total: '총액', vehicle: '차량', valid: '견적 유효기간',
            included: '포함', extra: '불포함', overtime: '초과 시간: 시간당 {x}', terms: '결제·취소 안내', note: '담당자 메모',
            accept: '이 견적으로 진행하기', accept_again: '한 번 더 누르면 확정됩니다',
            accepted: '감사합니다! 결제 안내를 곧 보내드리겠습니다.',
            request: '요청 내용', itinerary: '작성하신 일정', ref: '접수번호',
            messages: '문의·변경 요청', empty: '날짜, 차량, 가격, 픽업 장소 등 무엇이든 물어보세요.',
            msg_ph: '메시지를 입력하세요', send: '보내기', sending: '보내는 중...', you: '나', staff: 'Korea Bus Charter', system_accepted: '이 견적으로 진행을 요청하셨습니다.',
            err: '문제가 발생했습니다. 다시 시도해 주세요.', bad_link: '링크가 올바르지 않거나 만료되었습니다. 가장 최근 메일의 링크를 이용해 주세요.',
            usd_line: '약 {x} (오늘 환율 기준 · 결제는 원화)', pay_book: '지금 예약하기 · {x} 결제', pay_deposit_book: '지금 예약하기 · 예약금 {x} 결제', pay_balance: '남은 금액 {x} 결제', pay_note: '토스페이먼츠 안전 카드 결제입니다. 결제 직후 제휴 버스 회사와 차량을 확정하며, 배차가 안 되면 전액 환불해 드립니다.', deposit_note: '남은 {x}은 나중에 결제합니다.', pay_later: '계좌이체를 원하시거나 궁금한 점이 있으신가요? 결제 없이 먼저 진행 요청하기', paid_line: '{x} 결제 완료', receipt: '영수증', refunded: '{x} 환불', due_line: '남은 금액: {x}', pay_pending: '결제사에서 결제를 확인하고 있습니다. 완료되면 바로 메일로 알려드립니다.', paid_full: '전액 결제 완료', paid_ok: '결제가 완료되었습니다! 영수증을 메일로 보내드렸고, 곧 예약 확정 메일을 보내드립니다.', pay_cancel: '결제를 취소하셨습니다. 언제든 다시 시도하실 수 있습니다.', pay_fail: '결제가 완료되지 않았습니다 ({c}). 다시 시도하시거나 메시지를 남겨주세요.', paying: '안전 결제창을 여는 중...', accepted_paid: '결제가 확인되었습니다. 제휴 버스 회사와 차량을 확정하고 있으며, 곧 예약 확정 메일을 보내드립니다.', sys_paid: '결제 완료', sys_refunded: '환불 처리'
        },
        ja: {
            st_expired: 'お見積り期限切れ', err_expired: 'お見積りの期限が切れています。メッセージをいただければ新しいお見積りをお送りします。', contact: 'お困りの際は info@koreabuscharter.com までメールください', kst: 'KST',
            st_booked: '予約確定', st_closed: '終了',
            expired: 'このお見積りは{date}に期限切れとなりました。メッセージをいただければ更新いたします。',
            decline: '必要なくなりました', decline_again: 'もう一度押すとご依頼を終了します', closed: 'このご依頼は終了しています。新しいお見積りが必要な場合はメッセージをお送りください。', completed: 'ご利用ありがとうございました！次のご旅行もメッセージ一つでお見積りをご用意します。',
            booked: 'ご予約が確定しました。出発前にドライバー情報をお送りします。',
            sys_accepted: 'このお見積りで進めるとご連絡いただきました。', sys_declined: 'ご依頼を終了されました。', sys_booked: 'ご予約が確定しました。', sys_closed: 'ご依頼は終了しました。', sys_reopened: 'ご依頼が再開されました。',
            st_requested: 'お見積り準備中', st_quoted: 'お見積り到着', st_accepted: 'ご予約手続き中',
            preparing: '提携バス会社に配車可能か確認しています。お見積りができ次第、メールでお知らせします。',
            offer: 'お見積り', total: '合計金額', vehicle: '車両', valid: '有効期限',
            included: '含まれるもの', extra: '含まれないもの', overtime: '超過時間：1時間あたり {x}', terms: 'お支払い・キャンセル', note: '担当者より',
            accept: 'このお見積りで進める', accept_again: 'もう一度押すと確定します',
            accepted: 'ありがとうございます！まもなくお支払いのご案内をお送りします。',
            request: 'ご依頼内容', itinerary: 'ご入力の旅程', ref: '受付番号',
            messages: 'ご質問・変更のご希望', empty: '日程、車両、金額、乗車場所など、何でもお尋ねください。',
            msg_ph: 'メッセージを入力', send: '送信', sending: '送信中...', you: 'あなた', staff: 'Korea Bus Charter', system_accepted: 'このお見積りで進めるとご連絡いただきました。',
            err: 'エラーが発生しました。もう一度お試しください。', bad_link: 'リンクが無効か期限切れです。最新のメールのリンクをご利用ください。',
            usd_line: '約{x}（本日のレート・お支払いはウォン）', pay_book: '今すぐ予約 · {x}を支払う', pay_deposit_book: '今すぐ予約 · 予約金{x}を支払う', pay_balance: '残額{x}を支払う', pay_note: 'Toss Paymentsによる安全なカード決済です。お支払い後すぐに提携バス会社と車両を確定し、手配できない場合は全額返金いたします。', deposit_note: '残りの{x}は後日お支払いいただきます。', pay_later: '銀行振込をご希望、またはご質問がありますか？ お支払いなしで先に進める', paid_line: '{x} お支払い済み', receipt: '領収書', refunded: '{x} 返金', due_line: '残額：{x}', pay_pending: '決済会社でお支払いを確認しています。完了しだいメールでお知らせします。', paid_full: '全額お支払い済み', paid_ok: 'お支払いが完了しました！領収書をメールでお送りしました。まもなく予約確定メールをお送りします。', pay_cancel: 'お支払いはキャンセルされました。いつでも再度お試しいただけます。', pay_fail: 'お支払いが完了しませんでした（{c}）。もう一度お試しいただくか、メッセージをお送りください。', paying: '安全な決済画面を開いています...', accepted_paid: 'お支払いを確認しました。提携バス会社と車両を確定中です。まもなく予約確定メールをお送りします。', sys_paid: 'お支払い完了', sys_refunded: '返金処理'
        },
        zh: {
            st_expired: '报价已过期', err_expired: '报价已过期，请给我们留言以获取新的报价。', contact: '如需帮助，请发邮件至 info@koreabuscharter.com', kst: 'KST',
            st_booked: '预订已确认', st_closed: '已关闭',
            expired: '此报价已于 {date} 过期。给我们留言，我们会为您更新报价。',
            decline: '我不再需要了', decline_again: '再按一次关闭此请求', closed: '此请求已关闭。如需新的报价，请给我们留言。', completed: '感谢您的乘坐！下次出行只需留言，我们即可为您准备报价。',
            booked: '您的预订已确认。出发前我们会发送司机信息。',
            sys_accepted: '您已确认按此报价预订。', sys_declined: '您已关闭此请求。', sys_booked: '预订已确认。', sys_closed: '此请求已关闭。', sys_reopened: '此请求已重新开启。',
            st_requested: '报价准备中', st_quoted: '报价已送达', st_accepted: '预订处理中',
            preparing: '我们正在向合作巴士公司确认车辆，报价准备好后会立即通过邮件通知您。',
            offer: '报价', total: '总价', vehicle: '车辆', valid: '有效期至',
            included: '包含', extra: '不包含', overtime: '超时费用：每小时 {x}', terms: '付款与取消', note: '我们的留言',
            accept: '按此报价预订', accept_again: '再按一次确认',
            accepted: '谢谢！我们会尽快发送付款信息。',
            request: '您的请求', itinerary: '您填写的行程', ref: '受理编号',
            messages: '咨询或修改', empty: '日期、车辆、价格、上车地点等，任何问题都可以问我们。',
            msg_ph: '输入留言', send: '发送', sending: '发送中...', you: '您', staff: 'Korea Bus Charter', system_accepted: '您已确认按此报价预订。',
            err: '出现问题，请重试。', bad_link: '链接无效或已过期，请使用最新邮件中的链接。',
            usd_line: '约{x}（今日汇率 · 以韩元付款）', pay_book: '立即预订 · 支付 {x}', pay_deposit_book: '立即预订 · 支付定金 {x}', pay_balance: '支付余款 {x}', pay_note: '由 Toss Payments 提供安全刷卡支付。付款后我们会立即与合作巴士公司确认车辆，如无法安排将全额退款。', deposit_note: '余款 {x} 稍后支付。', pay_later: '想用银行转账或有疑问？先确认、稍后付款', paid_line: '已支付 {x}', receipt: '收据', refunded: '已退款 {x}', due_line: '待付余额：{x}', pay_pending: '支付公司正在确认您的付款，完成后我们会立即通过邮件通知您。', paid_full: '已全额付款', paid_ok: '付款成功！收据已发送至您的邮箱，稍后我们会发送预订确认。', pay_cancel: '您已取消付款，可以随时重新支付。', pay_fail: '付款未完成（{c}）。请重试或给我们留言。', paying: '正在打开安全支付页面...', accepted_paid: '已确认您的付款。我们正在与合作巴士公司确认车辆，稍后会发送预订确认邮件。', sys_paid: '付款完成', sys_refunded: '退款已处理'
        }
    };

    const params = new URLSearchParams(window.location.search);
    const ref = params.get('ref') || '';
    const token = params.get('t') || '';
    const root = document.getElementById('quoteView');
    let STR = I18N.en;
    const t = (key, vars) => {
        let s = STR[key] !== undefined ? STR[key] : I18N.en[key];
        if (vars) Object.keys(vars).forEach(k => { s = s.replace('{' + k + '}', vars[k]); });
        return s;
    };
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const list = items => items.map(i => `<li>${esc(i)}</li>`).join('');

    async function api(method, body) {
        const url = 'quote-thread.php' + (method === 'GET' ? `?role=customer&ref=${encodeURIComponent(ref)}&t=${encodeURIComponent(token)}` : '');
        const res = await fetch(url, method === 'GET' ? {} : {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ role: 'customer', ref, t: token }, body))
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) throw new Error(data.error || res.status);
        return data;
    }

    function render(d) {
        STR = I18N[d.lang] || I18N.en;
        document.documentElement.lang = d.lang;
        const o = d.offer;
        const offerHtml = o ? `
            <div class="qv-summary">
                <span class="qv-label">${esc(t('total'))}</span>
                <strong class="qv-price">${esc(o.price)}</strong>${o.vat ? ` <span class="qv-small">(${esc(o.vat)})</span>` : ''}${o.usd ? `<span class="qv-usd">${esc(t('usd_line', { x: o.usd }))}</span>` : ''}
                <div class="qv-summary-grid">
                    <div><span class="qv-label">${esc(t('vehicle'))}</span><strong>${esc(o.vehicle)}</strong></div>
                    ${['booked', 'accepted'].includes(d.status) ? '' : `<div><span class="qv-label">${esc(t('valid'))}</span><strong>${esc(o.valid_until)}</strong></div>`}
                </div>
            </div>
            ${o.note ? `<div class="qv-note"><span class="qv-label">${esc(t('note'))}</span><p>${esc(o.note)}</p></div>` : ''}
            <hr class="qv-divider">
            <div class="qv-costs">
                <div><p class="qv-section-title">${esc(t('included'))}</p><ul class="qv-inc">${list(o.included)}</ul></div>
                ${o.extra.length ? `<div><p class="qv-section-title">${esc(t('extra'))}</p><ul class="qv-ext">${list(o.extra)}</ul></div>` : ''}
            </div>
            ${o.overtime ? `<p class="qv-small qv-extra-info">${esc(t('overtime', { x: o.overtime }))}</p>` : ''}
            ${o.terms.length ? `<details class="qv-terms"><summary>${esc(t('terms'))}</summary><p>${o.terms.map(esc).join('<br>')}</p></details>` : ''}
            ${offerAction(d, o)}`
            : `<p class="qv-preparing">${esc(t(d.status === 'closed' ? (d.closed_kind === 'completed' ? 'completed' : 'closed') : 'preparing'))}</p>`;

        const msgs = d.messages.map(m => {
            if (m.from === 'system') return `<div class="qv-msg qv-msg-system">${esc(t('sys_' + m.type) || '')}${['paid', 'refunded'].includes(m.type) && m.text ? ' ' + esc(m.text) : ''} · ${esc(m.at)} ${esc(t('kst'))}</div>`;
            const mine = m.from === 'customer';
            return `<div class="qv-msg ${mine ? 'qv-msg-mine' : ''}"><span class="qv-msg-who">${esc(mine ? t('you') : t('staff'))} · ${esc(m.at)} ${esc(t('kst'))}</span><p>${esc(m.text)}</p></div>`;
        }).join('');

        const canDecline = ['requested', 'quoted'].includes(d.status);
        const expired = !!(o && o.expired && d.status === 'quoted');
        const badge = expired ? 'expired' : d.status;
        const title = d.status === 'closed' ? t('st_closed') : (o ? t('offer') : t('st_requested'));
        const summary = d.summary || '';
        root.innerHTML = `
        <div class="quote-form">
            <div class="qv-head">
                <span class="qv-badge qv-${esc(badge)}">${esc(t('st_' + badge))}</span>
                <span class="qv-ref">${esc(t('ref'))} ${esc(d.ref)}</span>
            </div>
            <h2 class="qv-title">${esc(title)}</h2>
            ${summary ? `<p class="qv-summary-line">${esc(summary)}</p>` : ''}
            ${offerHtml}
            <hr class="qv-divider">
            <details class="qv-toggle">
                <summary>${esc(t('request'))}</summary>
                <dl class="qv-dl">${d.request.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
                ${d.itinerary ? `<pre class="op-sheet">${esc(d.itinerary)}</pre>` : ''}
            </details>
        </div>

        <div class="quote-form">
            <p class="qv-section-title">${esc(t('messages'))}</p>
            <div class="qv-thread">${msgs || `<p class="qv-small">${esc(t('empty'))}</p>`}</div>
            <form class="qv-reply" data-reply>
                <textarea name="text" rows="3" maxlength="2000" required placeholder="${esc(t('msg_ph'))}"></textarea>
                <div class="qv-reply-actions"><button type="submit" class="btn btn-primary">${esc(t('send'))}</button></div>
            </form>
        </div>
        ${canDecline ? `<p class="qv-decline-wrap"><button type="button" class="qv-decline" data-decline>${esc(t('decline'))}</button></p>` : ''}`;

        const pay = root.querySelector('[data-pay]');
        if (pay) pay.addEventListener('click', () => startPayment(pay));
        // 견적 폼에서 "예약하고 결제하기"로 넘어온 경우 결제창을 바로 엶 (한 번만)
        if (pay && params.get('autopay') && !render.autopaid) {
            render.autopaid = true;
            history.replaceState(null, '', `${location.pathname}?ref=${encodeURIComponent(ref)}&t=${encodeURIComponent(token)}#pay`);
            startPayment(pay);
        }
        if (location.hash === '#pay' && !render.scrolled) {
            render.scrolled = true;
            const target = root.querySelector('#pay');
            if (target) setTimeout(() => target.scrollIntoView({ block: 'center' }), 50);
        }

        const accept = root.querySelector('[data-accept]');
        if (accept) {
            // 실수로 누르는 것을 막기 위해 두 번 눌러야 확정 (브라우저 확인창 대신)
            accept.addEventListener('click', async () => {
                if (!accept.dataset.armed) {
                    accept.dataset.armed = '1';
                    accept.textContent = t('accept_again');
                    return;
                }
                accept.disabled = true;
                try {
                    await api('POST', { action: 'accept' });
                    load();
                } catch (err) {
                    showError(err.message === 'Quote expired' ? t('err_expired') : t('err'));
                    load();
                }
            });
        }

        const decline = root.querySelector('[data-decline]');
        if (decline) {
            decline.addEventListener('click', async () => {
                if (!decline.dataset.armed) {
                    decline.dataset.armed = '1';
                    decline.textContent = t('decline_again');
                    return;
                }
                decline.disabled = true;
                try {
                    await api('POST', { action: 'decline' });
                    load();
                } catch (err) {
                    showError(t('err'));
                    load();
                }
            });
        }

        const form = root.querySelector('[data-reply]');
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const button = form.querySelector('button');
            button.disabled = true;
            button.textContent = t('sending');
            try {
                await api('POST', { action: 'comment', text: form.elements.text.value });
                load();
            } catch (err) {
                button.disabled = false;
                button.textContent = t('send');
                showError(t('err'));
            }
        });
    }

    // 화면 위쪽에 잠깐 보이는 오류 안내 (버튼 글자는 원래대로)
    function showError(message) {
        let el = document.querySelector('.qv-error');
        if (!el) {
            el = document.createElement('p');
            el.className = 'qv-error';
            root.before(el);
        }
        el.textContent = message;
        el.hidden = false;
        clearTimeout(showError.timer);
        showError.timer = setTimeout(() => { el.hidden = true; }, 6000);
    }

    // 견적 아래 버튼 영역: 상태·유효기간·결제 현황에 따라
    function offerAction(d, o) {
        return `<div id="pay" class="qv-action">${offerActionInner(d, o)}</div>`;
    }

    function offerActionInner(d, o) {
        const p = d.payment || {};
        const canPay = p.enabled && p.next >= 1000;
        const payBtn = label => `<button type="button" class="btn btn-primary btn-large" data-pay>${esc(label)}</button>`;
        const firstLabel = p.next_kind === 'deposit' ? t('pay_deposit_book', { x: p.next_text }) : t('pay_book', { x: p.next_text });
        if (d.status === 'booked') return `<p class="qv-accepted">📌 ${esc(t('booked'))}</p>${paidList(p)}${canPay ? payBtn(t('pay_balance', { x: p.next_text })) : ''}`;
        if (d.status === 'accepted') {
            return `<p class="qv-accepted">✅ ${esc(t(p.paid ? 'accepted_paid' : 'accepted'))}</p>${paidList(p)}`
                + (canPay ? payBtn(p.paid ? t('pay_balance', { x: p.next_text }) : firstLabel) + `<p class="qv-small qv-pay-note">🔒 ${esc(t('pay_note'))}</p>` : '');
        }
        if (d.status === 'closed') return `<p class="qv-preparing">${esc(t(d.closed_kind === 'completed' ? 'completed' : 'closed'))}</p>${paidList(p)}`;
        if (o.expired) return `<p class="qv-preparing">${esc(t('expired', { date: o.valid_until }))}</p>`;
        if (!canPay) return `<button type="button" class="btn btn-primary btn-large" data-accept>${esc(t('accept'))}</button>`;
        // 결제가 켜져 있으면 "예약 + 결제"를 한 번에. 계좌이체·문의를 원하는 고객을 위해 결제 없이 수락하는 길도 남김
        return payBtn(firstLabel)
            + (p.next_kind === 'deposit' ? `<p class="qv-small qv-pay-note">${esc(t('deposit_note', { x: krwText(p.due - p.next) }))}</p>` : '')
            + `<p class="qv-small qv-pay-note">🔒 ${esc(t('pay_note'))}</p>`
            // 표준가 예약은 결제로 바로 진행 (질문은 아래 메시지로). 견적 건만 결제 없이 수락하는 길을 남김
            + (o.instant ? '' : `<button type="button" class="qv-later" data-accept>${esc(t('pay_later'))}</button>`);
    }

    const krwText = n => '₩' + Number(n).toLocaleString('en-US');

    function paidList(p) {
        const rows = (p.receipts || []).map(r => `<li>${esc(t('paid_line', { x: r.amount }))}${r.at ? ' · ' + esc(r.at) : ''}`
            + (r.refunded ? ' · ' + esc(t('refunded', { x: r.refunded })) : '')
            + (r.receipt_url ? ` · <a href="${esc(r.receipt_url)}" target="_blank" rel="noopener">${esc(t('receipt'))}</a>` : '') + '</li>');
        if (!rows.length) return '';
        if (p.paid) rows.push(`<li><strong>${esc(p.due ? t('due_line', { x: p.due_text }) : t('paid_full'))}</strong></li>`);
        return `<ul class="qv-paid">${rows.join('')}</ul>`;
    }

    function loadScript(src) {
        if (document.querySelector(`script[src="${src}"]`)) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = src;
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    function loadToss() {
        return window.TossPayments ? Promise.resolve() : loadScript('https://js.tosspayments.com/v2/standard');
    }

    // 결제: 금액·주문번호는 서버가 정하고, 결제창이 끝나면 quote-pay.php 가 승인 후 이 페이지로 돌려보냄
    async function startPayment(btn) {
        const label = btn.textContent;
        btn.disabled = true;
        btn.textContent = t('paying');
        try {
            const r = await api('POST', { action: 'pay_start' });
            if (r.provider === 'payverse') {
                // PayVerse 통합결제창: 결제 후 returnUrl(quote-pay.php)로 돌아옴
                await loadScript(r.sdk_url);
                window.payVerse.requestUI(r.params);
                return;
            }
            await loadToss();
            const payment = window.TossPayments(r.client_key).payment({ customerKey: r.customer_key });
            await payment.requestPayment({
                method: 'CARD',
                amount: { currency: 'KRW', value: r.amount },
                orderId: r.order_id,
                orderName: r.order_name,
                successUrl: r.success_url,
                failUrl: r.fail_url,
                customerEmail: r.customer_email,
                customerName: r.customer_name,
                card: { useEscrow: false, flowMode: 'DEFAULT', useCardPoint: false, useAppCardOnly: false }
            });
        } catch (err) {
            // PC 결제창을 닫으면 여기로 옴 (모바일은 failUrl 로 이동)
            if (err && err.code === 'USER_CANCEL') showNotice(t('pay_cancel'));
            else showError(err && err.message === 'Quote expired' ? t('err_expired') : t('pay_fail', { c: (err && (err.code || err.message)) || '?' }));
            btn.disabled = false;
            btn.textContent = label;
        }
    }

    // 결제창에서 돌아온 결과 안내 (주소의 paid / pay_error 는 한 번만 보여주고 지움)
    function showPayResult() {
        const code = params.get('pay_error');
        if (params.get('paid')) showNotice(t('paid_ok'), true);
        else if (params.get('pay_pending')) showNotice(t('pay_pending'));
        else if (code) code === 'PAY_PROCESS_CANCELED' || code === 'USER_CANCEL' ? showNotice(t('pay_cancel')) : showError(t('pay_fail', { c: code }));
        if (params.get('paid') || params.get('pay_pending') || code) {
            history.replaceState(null, '', `${location.pathname}?ref=${encodeURIComponent(ref)}&t=${encodeURIComponent(token)}`);
        }
    }

    function showNotice(message, success) {
        let el = document.querySelector('.qv-notice');
        if (!el) {
            el = document.createElement('p');
            el.className = 'qv-notice';
            root.before(el);
        }
        el.classList.toggle('qv-notice-ok', !!success);
        el.textContent = message;
        el.hidden = false;
    }

    async function load() {
        try {
            render(await api('GET'));
        } catch (err) {
            root.innerHTML = `<div class="quote-form op-card"><p class="op-status op-error">${esc(t('bad_link'))}</p><p class="qv-small">${esc(t('contact'))}</p></div>`;
        }
    }

    // 다른 창에 있다가 돌아오면 새 메시지·견적을 다시 불러옴
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && ref && token && !root.querySelector('textarea:focus')) load();
    });

    if (!ref || !token) {
        root.innerHTML = `<div class="quote-form op-card"><p class="op-status op-error">${esc(t('bad_link'))}</p></div>`;
    } else {
        load().then(showPayResult); // 고객 언어를 알고 난 뒤에 안내
    }
})();
