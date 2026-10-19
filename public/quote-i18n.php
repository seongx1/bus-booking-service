<?php
/**
 * 고객 언어(en/ko/ja/zh) 문구와 고객용 요약·메일 본문
 * quote-submit.php · quote-thread.php 공통
 */

const MAIL = [
    'en' => [
        'subject' => '[{ref}] We received your quote request',
        'hello' => 'Hi {name},',
        'intro' => "Thank you for your quote request. Your reference number is {ref}.",
        'received' => 'What we received:',
        'ask' => 'To prepare an accurate quote, please reply to this email with:',
        'reply' => 'To add or change anything, use the link above or simply reply to this email. There is no need to submit the form again.',
        'view_link' => "Check your request or send us a message here:\n{link}",
        'offer_subject' => '[{ref}] Your quote is ready', 'offer_intro' => 'Your quote is ready.',
        'offer_total' => 'Total', 'offer_vehicle' => 'Vehicle', 'offer_valid' => 'Valid until',
        'offer_link' => "See the full details, ask a question or confirm your booking here:\n{link}",
        'msg_subject' => '[{ref}] New message about your quote', 'msg_intro' => 'Message from Korea Bus Charter',
        'msg_link' => "Read and reply here:\n{link}",
        'instant_subject' => '[{ref}] Your booking request and price', 'instant_intro' => 'Thank you for your booking request. Here is your price. Pay online to book, or simply reply to this email.', 'reject_subject' => '[{ref}] We could not confirm your booking', 'reject_intro' => 'We are very sorry. We could not secure a vehicle for your trip, so we are unable to confirm this booking.', 'reject_refund' => 'Your payment of {x} has been refunded in full. Card refunds usually appear within 3–7 business days.', 'usd_approx' => 'approx. {x} at today\'s rate, charged in KRW', 'vat_included' => 'VAT included', 'pay_online' => "Book and pay online by card (secure):\n{link}", 'paid_subject' => '[{ref}] Payment received', 'paid_intro' => 'Thank you! We received your payment.', 'paid_amount' => 'Paid', 'paid_due' => 'Balance due', 'paid_full' => 'Paid in full', 'paid_receipt' => 'Receipt', 'paid_next' => 'We are now confirming the bus with our partner company and will email your booking confirmation shortly (usually within 1 business day).', 'kind' => ['deposit' => 'Deposit', 'full' => 'Full payment', 'balance' => 'Balance'], 'refund_subject' => '[{ref}] Refund processed', 'refund_intro' => 'We have processed a refund for your booking.', 'refund_amount' => 'Refunded', 'refund_note' => 'Card refunds usually appear within 3–7 business days, depending on your card issuer.', 'ap_return' => 'Departure', 'payment' => 'Payment:',
        'arr' => 'flight arrival', 'dep' => 'flight departure', 'start' => 'Start', 'places' => 'Places', 'pax_unit' => '', 'sep' => ', ',
        'included_offer' => 'Included:', 'extra_offer' => 'Not included:',
        'accepted_subject' => '[{ref}] We received your confirmation', 'accepted_intro' => 'Thank you! We received your confirmation for this quote.',
        'accepted_next' => 'We are now confirming the bus with our partner and will send you the booking confirmation and payment details shortly.',
        'booked_note' => 'Questions or changes? Simply reply to this email.',
        'lug' => ['none' => 'No luggage', 'one' => 'About 1 suitcase per person', 'many' => 'Lots of luggage / special items'],
        'offer_reply' => 'To book, simply reply to this email with "Yes, please book". For questions or changes, just reply as well.',
        'online' => "Prefer online? View the quote and reply here:\n{link}",
        'msg_reply' => 'You can reply directly to this email.',
        'overtime_line' => 'Extra hours: {x} per hour',
        'booked_subject' => '[{ref}] Your booking is confirmed', 'booked_intro' => 'Your bus is booked. Thank you!',
        'booked_link' => "Your booking details and messages:\n{link}",
        'next' => "What happens next:\n1. We check availability with our partner bus companies.\n2. We email you a quote with everything that is included.\n3. You confirm, and we book your bus.",
        'included' => 'Included in our quotes:', 'extra' => 'Not included (charged only if needed):',
        'deposit' => 'A {p}% deposit confirms your booking. The balance is due by {date}.',
        'deposit_full' => 'Full payment is due at booking for trips departing within {d} days.',
        'cancel' => 'Cancellation policy (for travel on {date}):', 'cancel_tier' => 'Cancel by {date}: {r}% refund', 'cancel_none' => 'After {date}: no refund',
        'cost' => ['vehicle' => 'Vehicle', 'driver' => 'Driver', 'fuel' => 'Fuel', 'tolls' => 'Highway tolls', 'parking' => 'Parking', 'insurance' => 'Insurance', 'vat' => 'VAT',
            'driver_meals' => "Driver's meals", 'driver_lodging' => "Driver's accommodation (overnight trips)", 'overtime' => 'Extra hours beyond the agreed schedule', 'entrance_fees' => 'Entrance fees', 'guide' => 'Tour guide'],
        'trip' => 'Trip', 'date' => 'Date', 'route' => 'Route', 'pax' => 'Passengers', 'luggage' => 'Luggage', 'itinerary' => 'Itinerary', 'itinerary_v' => 'received as you wrote it',
        'bags' => '{l} large / {c} carry-on', 'hours' => 'about {h} hours', 'return' => 'Return',
        'type' => ['airport' => 'Airport transfer', 'transfer' => 'Point-to-point transfer', 'day' => 'Day charter', 'multi' => 'Multi-day charter', 'other' => 'Charter inquiry'],
        'airport' => ['icn1' => 'Incheon Airport T1', 'icn2' => 'Incheon Airport T2', 'gmp' => 'Gimpo Airport', 'pus' => 'Gimhae Airport (Busan)', 'cju' => 'Jeju Airport', 'port' => 'Incheon Cruise Terminal', 'other' => 'Airport (to be confirmed)'],
        'missing' => ['airport' => 'Which airport or port', 'flight' => 'Your flight number(s)', 'luggage' => 'Number of suitcases and carry-on bags (or "no luggage")', 'places' => 'Places you would like to visit', 'date' => 'Travel dates', 'pax' => 'Number of passengers', 'stay' => 'Hotel or area where you will stay (or pickup address)', 'time' => 'Start time or hours needed each day'],
    ],
    'ko' => [
        'subject' => '[{ref}] 견적 요청이 접수되었습니다',
        'hello' => '{name}님, 안녕하세요.',
        'intro' => '견적 요청 감사합니다. 접수번호는 {ref} 입니다.',
        'received' => '접수된 내용:',
        'ask' => '정확한 견적을 위해 아래 내용을 이 메일에 답장으로 알려주세요:',
        'reply' => '내용을 추가하거나 바꾸려면 위 링크를 이용하시거나 이 메일에 답장해 주세요. 폼을 다시 제출하지 않으셔도 됩니다.',
        'view_link' => "접수 내용 확인과 문의는 여기에서 하실 수 있습니다:\n{link}",
        'offer_subject' => '[{ref}] 견적이 준비되었습니다', 'offer_intro' => '요청하신 견적이 준비되었습니다.',
        'offer_total' => '총액', 'offer_vehicle' => '차량', 'offer_valid' => '견적 유효기간',
        'offer_link' => "세부 내용 확인, 문의, 예약 진행은 여기에서 하실 수 있습니다:\n{link}",
        'msg_subject' => '[{ref}] 견적 관련 새 메시지', 'msg_intro' => '담당자 메시지입니다',
        'msg_link' => "확인하고 답장하기:\n{link}",
        'instant_subject' => '[{ref}] 예약 요청과 요금 안내', 'instant_intro' => '예약 요청해 주셔서 감사합니다. 요금은 아래와 같습니다. 온라인으로 결제하시면 바로 예약이 진행되며, 이 메일에 답장하셔도 됩니다.', 'reject_subject' => '[{ref}] 예약을 확정하지 못했습니다', 'reject_intro' => '죄송합니다. 요청하신 일정에 차량을 확보하지 못해 예약을 확정하지 못했습니다.', 'reject_refund' => '결제하신 {x}은 전액 환불했습니다. 카드 환불은 카드사에 따라 보통 영업일 3~7일 안에 반영됩니다.', 'usd_approx' => '약 {x}, 오늘 환율 기준 · 결제는 원화', 'vat_included' => '부가세 포함', 'pay_online' => "카드로 바로 예약·결제하기 (안전 결제):\n{link}", 'paid_subject' => '[{ref}] 결제가 완료되었습니다', 'paid_intro' => '결제해 주셔서 감사합니다. 결제가 정상적으로 완료되었습니다.', 'paid_amount' => '결제 금액', 'paid_due' => '남은 금액', 'paid_full' => '전액 결제 완료', 'paid_receipt' => '영수증', 'paid_next' => '지금 제휴 버스 회사와 차량을 확정하고 있으며, 곧(보통 영업일 1일 이내) 예약 확정 메일을 보내드립니다.', 'kind' => ['deposit' => '예약금', 'full' => '전액', 'balance' => '잔금'], 'refund_subject' => '[{ref}] 환불이 처리되었습니다', 'refund_intro' => '예약 건의 환불을 처리했습니다.', 'refund_amount' => '환불 금액', 'refund_note' => '카드 환불은 카드사에 따라 보통 영업일 3~7일 안에 반영됩니다.', 'ap_return' => '출국', 'payment' => '결제 안내:',
        'arr' => '항공편 도착', 'dep' => '항공편 출발', 'start' => '출발', 'places' => '방문지', 'pax_unit' => '명', 'sep' => ', ',
        'included_offer' => '포함:', 'extra_offer' => '불포함:',
        'accepted_subject' => '[{ref}] 진행 요청을 받았습니다', 'accepted_intro' => '감사합니다! 아래 견적으로 진행 요청을 받았습니다.',
        'accepted_next' => '지금 협력 버스회사에 차량을 확정하고 있으며, 곧 예약 확정과 결제 안내를 보내드리겠습니다.',
        'booked_note' => '문의나 변경은 이 메일에 답장해 주세요.',
        'lug' => ['none' => '짐 없음', 'one' => '1인 캐리어 1개 정도', 'many' => '짐 많음·특수 짐'],
        'offer_reply' => '예약하시려면 이 메일에 "예약할게요"라고 답장만 해주세요. 문의나 변경 요청도 답장으로 주시면 됩니다.',
        'online' => "온라인으로 확인·답장하기 (선택):\n{link}",
        'msg_reply' => '이 메일에 바로 답장하셔도 됩니다.',
        'overtime_line' => '초과 시간: 시간당 {x}',
        'booked_subject' => '[{ref}] 예약이 확정되었습니다', 'booked_intro' => '버스 예약이 확정되었습니다. 감사합니다!',
        'booked_link' => "예약 내용 확인과 문의:\n{link}",
        'next' => "진행 순서:\n1. 협력 버스회사에 배차 가능 여부를 확인합니다.\n2. 포함 항목을 정리한 견적을 메일로 보내드립니다.\n3. 확인해 주시면 예약을 확정합니다.",
        'included' => '견적에 포함:', 'extra' => '불포함 (필요한 경우에만 청구):',
        'deposit' => '예약금 {p}%로 예약이 확정되며, 잔금은 {date}까지입니다.',
        'deposit_full' => '출발 {d}일 이내 예약은 예약 시 전액 결제입니다.',
        'cancel' => '취소 규정 ({date} 출발 기준):', 'cancel_tier' => '{date}까지 취소: {r}% 환불', 'cancel_none' => '{date} 이후: 환불 불가',
        'cost' => ['vehicle' => '차량', 'driver' => '기사', 'fuel' => '유류비', 'tolls' => '톨비', 'parking' => '주차비', 'insurance' => '보험', 'vat' => '부가세',
            'driver_meals' => '기사 식대', 'driver_lodging' => '기사 숙박 (숙박 일정)', 'overtime' => '약정 시간 초과 운행', 'entrance_fees' => '입장료', 'guide' => '가이드'],
        'trip' => '이동 유형', 'date' => '날짜', 'route' => '구간', 'pax' => '인원', 'luggage' => '짐', 'itinerary' => '일정', 'itinerary_v' => '작성하신 내용 그대로 접수',
        'bags' => '대형 {l}개 / 기내용 {c}개', 'hours' => '약 {h}시간', 'return' => '복귀',
        'type' => KO['type'],
        'airport' => KO['airport'],
        'missing' => ['airport' => '이용하실 공항 또는 항만', 'flight' => '항공편명', 'luggage' => '캐리어·기내용 가방 개수 (없으면 "짐 없음")', 'places' => '방문하실 곳', 'date' => '여행 날짜', 'pax' => '인원', 'stay' => '숙소 또는 머무실 지역 (또는 픽업 주소)', 'time' => '하루 시작 시간 또는 이용 시간'],
    ],
    'ja' => [
        'subject' => '[{ref}] お見積り依頼を受け付けました',
        'hello' => '{name} 様',
        'intro' => 'お見積りのご依頼ありがとうございます。受付番号は {ref} です。',
        'received' => '受付内容：',
        'ask' => '正確なお見積りのため、以下をこのメールにご返信ください：',
        'reply' => '内容の追加・変更は、上のリンクまたはこのメールへの返信でお知らせください。フォームの再送信は不要です。',
        'view_link' => "受付内容の確認・お問い合わせはこちら：\n{link}",
        'offer_subject' => '[{ref}] お見積りの準備ができました', 'offer_intro' => 'ご依頼のお見積りができました。',
        'offer_total' => '合計', 'offer_vehicle' => '車両', 'offer_valid' => '有効期限',
        'offer_link' => "詳細の確認・ご質問・ご予約はこちら：\n{link}",
        'msg_subject' => '[{ref}] お見積りに関する新しいメッセージ', 'msg_intro' => '担当者からのメッセージです',
        'msg_link' => "確認して返信する：\n{link}",
        'instant_subject' => '[{ref}] ご予約リクエストと料金のご案内', 'instant_intro' => 'ご予約リクエストありがとうございます。料金は以下のとおりです。オンラインでお支払いいただくとすぐに予約手続きを進めます。このメールへの返信でも承ります。', 'reject_subject' => '[{ref}] ご予約を確定できませんでした', 'reject_intro' => '大変申し訳ございません。ご希望の日程で車両を確保できず、ご予約を確定できませんでした。', 'reject_refund' => 'お支払いいただいた{x}は全額返金いたしました。カードの返金は通常3〜7営業日で反映されます。', 'usd_approx' => '約{x}・本日のレート、お支払いはウォン', 'vat_included' => '税込', 'pay_online' => "カードでそのまま予約・お支払い（安全な決済）：\n{link}", 'paid_subject' => '[{ref}] お支払いを承りました', 'paid_intro' => 'お支払いありがとうございます。決済が完了しました。', 'paid_amount' => 'お支払い額', 'paid_due' => '残額', 'paid_full' => '全額お支払い済み', 'paid_receipt' => '領収書', 'paid_next' => '現在、提携バス会社と車両を確定しております。まもなく（通常1営業日以内）予約確定メールをお送りします。', 'kind' => ['deposit' => '予約金', 'full' => '全額', 'balance' => '残金'], 'refund_subject' => '[{ref}] 返金を処理しました', 'refund_intro' => 'ご予約の返金を処理しました。', 'refund_amount' => '返金額', 'refund_note' => 'カードの返金はカード会社により通常3〜7営業日で反映されます。', 'ap_return' => '出国', 'payment' => 'お支払い：',
        'arr' => '便の到着', 'dep' => '便の出発', 'start' => '出発', 'places' => '訪問先', 'pax_unit' => '名', 'sep' => '、',
        'included_offer' => '含まれるもの：', 'extra_offer' => '含まれないもの：',
        'accepted_subject' => '[{ref}] ご依頼を承りました', 'accepted_intro' => 'ありがとうございます！以下のお見積りで進めるご連絡を受け付けました。',
        'accepted_next' => '現在、提携バス会社と車両を確定しております。まもなく予約確定とお支払いのご案内をお送りします。',
        'booked_note' => 'ご質問・変更はこのメールにご返信ください。',
        'lug' => ['none' => '荷物なし', 'one' => '1人スーツケース1個程度', 'many' => '荷物多め・特殊な荷物'],
        'offer_reply' => 'ご予約の場合は、このメールに「予約します」とご返信ください。ご質問・変更のご希望もご返信でどうぞ。',
        'online' => "オンラインで確認・返信する（任意）：\n{link}",
        'msg_reply' => 'このメールに直接ご返信いただけます。',
        'overtime_line' => '超過時間：1時間あたり {x}',
        'booked_subject' => '[{ref}] ご予約が確定しました', 'booked_intro' => 'バスのご予約が確定しました。ありがとうございます！',
        'booked_link' => "ご予約内容の確認・お問い合わせ：\n{link}",
        'next' => "今後の流れ：\n1. 提携バス会社に配車可能か確認します。\n2. 含まれる項目を明記したお見積りをメールでお送りします。\n3. ご確認いただければ予約を確定します。",
        'included' => 'お見積りに含まれるもの：', 'extra' => '含まれないもの（必要な場合のみ請求）：',
        'deposit' => '{p}%のデポジットで予約が確定し、残金は{date}までにお支払いください。',
        'deposit_full' => '出発まで{d}日以内のご予約は、予約時に全額お支払いいただきます。',
        'cancel' => 'キャンセル規定（{date}出発の場合）：', 'cancel_tier' => '{date}までのキャンセル：{r}%返金', 'cancel_none' => '{date}以降：返金不可',
        'cost' => ['vehicle' => '車両', 'driver' => 'ドライバー', 'fuel' => '燃料費', 'tolls' => '高速料金', 'parking' => '駐車料金', 'insurance' => '保険', 'vat' => '付加価値税',
            'driver_meals' => 'ドライバーの食事代', 'driver_lodging' => 'ドライバーの宿泊費（宿泊を伴う行程）', 'overtime' => '予定時間を超える運行', 'entrance_fees' => '入場料', 'guide' => 'ガイド'],
        'trip' => 'ご利用内容', 'date' => '日付', 'route' => '区間', 'pax' => '人数', 'luggage' => '荷物', 'itinerary' => '旅程', 'itinerary_v' => 'ご入力内容のとおり受付',
        'bags' => '大型 {l}個 / 機内持ち込み {c}個', 'hours' => '約{h}時間', 'return' => '帰り',
        'type' => ['airport' => '空港送迎', 'transfer' => '区間移動', 'day' => '1日貸切', 'multi' => '複数日貸切', 'other' => '貸切バスのお問い合わせ'],
        'airport' => ['icn1' => '仁川空港 T1', 'icn2' => '仁川空港 T2', 'gmp' => '金浦空港', 'pus' => '金海空港（釜山）', 'cju' => '済州空港', 'port' => '仁川クルーズターミナル', 'other' => '空港（未定）'],
        'missing' => ['airport' => 'ご利用の空港または港', 'flight' => '便名', 'luggage' => 'スーツケース・機内持ち込みバッグの数（なければ「荷物なし」）', 'places' => '訪問先', 'date' => '旅行日', 'pax' => '人数', 'stay' => '宿泊ホテルまたはエリア（または乗車場所）', 'time' => '1日の開始時刻または利用時間'],
    ],
    'zh' => [
        'subject' => '[{ref}] 已收到您的报价请求',
        'hello' => '{name}，您好：',
        'intro' => '感谢您的报价请求，您的受理编号是 {ref}。',
        'received' => '我们收到的信息：',
        'ask' => '为了准确报价，请回复此邮件告诉我们：',
        'reply' => '如需补充或修改，请使用上方链接或直接回复此邮件，无需重新提交表单。',
        'view_link' => "查看请求状态或给我们留言：\n{link}",
        'offer_subject' => '[{ref}] 您的报价已准备好', 'offer_intro' => '您的报价已准备好。',
        'offer_total' => '总价', 'offer_vehicle' => '车辆', 'offer_valid' => '有效期至',
        'offer_link' => "查看详情、提问或确认预订：\n{link}",
        'msg_subject' => '[{ref}] 关于报价的新消息', 'msg_intro' => '来自客服的消息',
        'msg_link' => "查看并回复：\n{link}",
        'instant_subject' => '[{ref}] 您的预订请求及价格', 'instant_intro' => '感谢您的预订请求。价格如下，在线付款即可立即预订，也可以直接回复此邮件。', 'reject_subject' => '[{ref}] 很抱歉，未能确认您的预订', 'reject_intro' => '非常抱歉，我们未能为您的行程安排到车辆，因此无法确认此预订。', 'reject_refund' => '您支付的{x}已全额退款，信用卡退款通常会在3–7个工作日内到账。', 'usd_approx' => '约{x}，按今日汇率，以韩元付款', 'vat_included' => '含增值税', 'pay_online' => "在线刷卡预订并付款（安全支付）：\n{link}", 'paid_subject' => '[{ref}] 已收到您的付款', 'paid_intro' => '感谢您的付款，支付已完成。', 'paid_amount' => '付款金额', 'paid_due' => '待付余额', 'paid_full' => '已全额付款', 'paid_receipt' => '收据', 'paid_next' => '我们正在与合作巴士公司确认车辆，稍后（通常1个工作日内）会发送预订确认邮件。', 'kind' => ['deposit' => '定金', 'full' => '全款', 'balance' => '尾款'], 'refund_subject' => '[{ref}] 退款已处理', 'refund_intro' => '我们已为您的预订办理退款。', 'refund_amount' => '退款金额', 'refund_note' => '信用卡退款通常会在3–7个工作日内到账（视发卡行而定）。', 'ap_return' => '离境', 'payment' => '付款方式：',
        'arr' => '航班抵达', 'dep' => '航班起飞', 'start' => '出发', 'places' => '游览地点', 'pax_unit' => '人', 'sep' => '、',
        'included_offer' => '包含：', 'extra_offer' => '不包含：',
        'accepted_subject' => '[{ref}] 已收到您的确认', 'accepted_intro' => '谢谢！我们已收到您按以下报价预订的确认。',
        'accepted_next' => '我们正在与合作巴士公司确认车辆，稍后会发送预订确认和付款信息。',
        'booked_note' => '如有问题或修改，请直接回复此邮件。',
        'lug' => ['none' => '无行李', 'one' => '每人约1个行李箱', 'many' => '行李较多/特殊物品'],
        'offer_reply' => '如需预订，直接回复此邮件“确认预订”即可。如有问题或修改，也请直接回复。',
        'online' => "在线查看并回复（可选）：\n{link}",
        'msg_reply' => '您可以直接回复此邮件。',
        'overtime_line' => '超时费用：每小时 {x}',
        'booked_subject' => '[{ref}] 您的预订已确认', 'booked_intro' => '您的巴士预订已确认，谢谢！',
        'booked_link' => "查看预订详情或留言：\n{link}",
        'next' => "接下来的流程：\n1. 我们向合作巴士公司确认车辆。\n2. 我们通过邮件发送列明包含项目的报价。\n3. 您确认后，我们为您预订车辆。",
        'included' => '报价包含：', 'extra' => '不包含（仅在需要时收取）：',
        'deposit' => '支付 {p}% 定金即可确认预订，尾款请于 {date} 前支付。',
        'deposit_full' => '出发前 {d} 天内的预订需在预订时全额付款。',
        'cancel' => '取消政策（{date} 出发）：', 'cancel_tier' => '{date} 前取消：退款 {r}%', 'cancel_none' => '{date} 之后：不予退款',
        'cost' => ['vehicle' => '车辆', 'driver' => '司机', 'fuel' => '燃油费', 'tolls' => '高速费', 'parking' => '停车费', 'insurance' => '保险', 'vat' => '增值税',
            'driver_meals' => '司机餐费', 'driver_lodging' => '司机住宿费（过夜行程）', 'overtime' => '超出约定时间的用车', 'entrance_fees' => '门票', 'guide' => '导游'],
        'trip' => '用车类型', 'date' => '日期', 'route' => '路线', 'pax' => '人数', 'luggage' => '行李', 'itinerary' => '行程', 'itinerary_v' => '已按您填写的内容收到',
        'bags' => '大行李箱 {l} 个 / 登机箱 {c} 个', 'hours' => '约 {h} 小时', 'return' => '回程',
        'type' => ['airport' => '机场接送', 'transfer' => '点对点用车', 'day' => '包车一天', 'multi' => '多日包车', 'other' => '包车咨询'],
        'airport' => ['icn1' => '仁川机场 T1', 'icn2' => '仁川机场 T2', 'gmp' => '金浦机场', 'pus' => '金海机场（釜山）', 'cju' => '济州机场', 'port' => '仁川邮轮码头', 'other' => '机场（待确认）'],
        'missing' => ['airport' => '使用的机场或港口', 'flight' => '航班号', 'luggage' => '大行李箱和登机箱数量（没有请写“无行李”）', 'places' => '想去的地方', 'date' => '出行日期', 'pax' => '人数', 'stay' => '入住酒店或区域（或上车地址）', 'time' => '每天的开始时间或用车时长'],
    ],
];

function fill(string $s, array $vars): string
{
    foreach ($vars as $k => $v) {
        $s = str_replace('{' . $k . '}', (string) $v, $s);
    }
    return $s;
}

function krw(int $n): string
{
    return '₩' . number_format($n);
}

/** 이용일 (여러 날·기타 문의는 자유 입력이라 없음) */
function trip_date(array $q): ?string
{
    $f = $q['fields'];
    $map = ['airport' => 'ap_date', 'transfer' => 'tr_date', 'day' => 'dy_date', 'multi' => 'mt_start'];
    return isset($map[$q['type']], $f[$map[$q['type']]]) ? $f[$map[$q['type']]] : null;
}

/** 고객 언어로 요청 요약 (라벨 => 값) */
function request_rows(array $q, array $m): array
{
    $f = $q['fields'];
    $rows = [$m['trip'] => $m['type'][$q['type']]];
    switch ($q['type']) {
        case 'airport':
            $ap = $m['airport'][$f['ap_airport'] ?? 'other'];
            if (($f['ap_airport'] ?? '') === 'other' && isset($f['ap_airport_other'])) {
                $ap = $f['ap_airport_other'];
            }
            $dropoff = ($f['ap_direction'] ?? '') === 'dropoff';
            $rows[$m['date']] = $f['ap_date'] . ' ' . $f['ap_time'] . ' (' . $m[$dropoff ? 'dep' : 'arr'] . (isset($f['ap_flight']) ? ' ' . $f['ap_flight'] : '') . ')';
            $rows[$m['route']] = $dropoff ? $f['ap_place'] . ' → ' . $ap : $ap . ' → ' . $f['ap_place'];
            if (($f['ap_direction'] ?? '') === 'both' && isset($f['ap_return_date'])) {
                $rows[$m['ap_return']] = $f['ap_return_date'] . ' ' . ($f['ap_return_time'] ?? '') . ' (' . $m['dep'] . ') · ' . $f['ap_place'] . ' → ' . $ap;
            }
            break;
        case 'transfer':
            $stops = array_values(array_filter([$f['tr_stop1'] ?? '', $f['tr_stop2'] ?? '', $f['tr_stop3'] ?? '']));
            $rows[$m['date']] = $f['tr_date'] . ' ' . $f['tr_time'];
            $rows[$m['route']] = implode(' → ', array_merge([$f['tr_from']], $stops, [$f['tr_to']]));
            if (!empty($f['tr_roundtrip'])) {
                $rows[$m['return']] = ($f['tr_return_date'] ?? '') . ' ' . ($f['tr_return_time'] ?? '');
            }
            break;
        case 'day':
            $rows[$m['date']] = $f['dy_date'] . ' ' . $f['dy_time'] . ', ' . fill($m['hours'], ['h' => $f['dy_hours'] ?? '?']);
            $rows[$m['start']] = $f['dy_start'];
            if (isset($f['dy_places'])) {
                $rows[$m['places']] = $f['dy_places'];
            }
            break;
        default:
            if (isset($f['mt_start'])) {
                $rows[$m['date']] = $f['mt_start'] . (isset($f['mt_end']) ? ' ~ ' . $f['mt_end'] : '');
            }
            $rows[$m['itinerary']] = $m['itinerary_v'];
            if (isset($f['mt_luggage'])) {
                $rows[$m['luggage']] = $m['lug'][$f['mt_luggage']];
            }
    }
    if (isset($f['pax'])) {
        $rows[$m['pax']] = $f['pax'] . $m['pax_unit'];
        if (isset($f['bags_large']) || isset($f['bags_carry'])) {
            $rows[$m['luggage']] = fill($m['bags'], ['l' => $f['bags_large'] ?? 0, 'c' => $f['bags_carry'] ?? 0]);
        }
    }
    if (isset($f['vehicle_pref'])) {
        $rows[$m['offer_vehicle']] = vehicle_name($f['vehicle_pref'], $q['lang']);
    }
    return $rows;
}

/** 포함·불포함 항목 키. 견적(offer)이 있으면 견적 기준, 없으면 정책 기준 */
function cost_split(array $q, array $policy, ?array $offer = null): array
{
    if ($offer) {
        return [$offer['included'], $offer['extra']];
    }
    $included = $policy['included'] ?? [];
    $extra = $policy['extra'] ?? [];
    if ($q['type'] === 'multi') {
        $included = array_merge($included, $policy['multi_day_included'] ?? []);
        $extra = array_merge($extra, $policy['multi_day_extra'] ?? []);
    }
    return [array_values(array_unique($included)), array_values(array_unique($extra))];
}

function list_join(array $items, array $m): string
{
    return implode($m['sep'] ?? ', ', $items);
}

function cost_labels(array $keys, array $m): array
{
    return array_map(function ($k) use ($m) {
        return $m['cost'][$k] ?? $k;
    }, $keys);
}

/** 출발일로 계산한 예약금·취소 안내 (정책에서 켠 항목만) */
function date_terms(array $q, array $m, array $policy): array
{
    $date = trip_date($q);
    $tz = new DateTimeZone('Asia/Seoul');
    $trip = $date ? DateTime::createFromFormat('!Y-m-d', $date, $tz) : false;
    if (!$trip) {
        return [];
    }
    $today = new DateTime('today', $tz);
    $before = function (int $days) use ($trip) {
        return (clone $trip)->modify('-' . $days . ' days');
    };
    $lines = [];

    $deposit = $policy['deposit'] ?? [];
    if (!empty($deposit['enabled'])) {
        $due = $before((int) $deposit['balance_days_before']);
        $lines[] = $due > $today
            ? fill($m['deposit'], ['p' => (int) $deposit['percent'], 'date' => $due->format('Y-m-d')])
            : fill($m['deposit_full'], ['d' => (int) $deposit['balance_days_before']]);
    }

    $cancel = $policy['cancellation'] ?? [];
    if (!empty($cancel['enabled']) && !empty($cancel['tiers'])) {
        $tiers = $cancel['tiers'];
        usort($tiers, function ($a, $b) {
            return $b['days_before'] <=> $a['days_before'];
        });
        $lines[] = fill($m['cancel'], ['date' => $date]);
        $last = null;
        foreach ($tiers as $tier) {
            $until = $before((int) $tier['days_before']);
            $last = $until;
            if ($until < $today) {
                continue; // 이미 지난 구간은 표시하지 않음
            }
            $lines[] = '- ' . fill($m['cancel_tier'], ['date' => $until->format('Y-m-d'), 'r' => (int) $tier['refund_percent']]);
        }
        $lines[] = '- ' . fill($m['cancel_none'], ['date' => $last->format('Y-m-d')]);
    }
    return $lines;
}

/** 접수 확인 메일 */
function mail_body(array $q, array $m, string $link): string
{
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', fill($m['intro'], ['ref' => $q['ref']]), '', $m['received']];
    foreach (request_rows($q, $m) as $label => $value) {
        $lines[] = '- ' . $label . ': ' . $value;
    }
    if ($q['missing']) {
        $lines[] = '';
        $lines[] = $m['ask'];
        foreach ($q['missing'] as $k) {
            $lines[] = '- ' . $m['missing'][$k];
        }
    }
    $policy = load_policy();
    list($included, $extra) = cost_split($q, $policy);
    if ($included || $extra) {
        $lines[] = '';
        if ($included) {
            $lines[] = $m['included'] . ' ' . list_join(cost_labels($included, $m), $m);
        }
        if ($extra) {
            $lines[] = $m['extra'] . ' ' . list_join(cost_labels($extra, $m), $m);
        }
    }
    $terms = date_terms($q, $m, $policy);
    if ($terms) {
        $lines[] = '';
        $lines = array_merge($lines, $terms);
    }
    $lines[] = '';
    $lines[] = $m['next'];
    $lines[] = '';
    $lines[] = fill($m['view_link'], ['link' => $link]);
    $lines[] = '';
    $lines[] = $m['reply'];
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/**
 * 견적 도착 메일: 고객이 사이트에 들어오지 않아도 이 메일만으로 결정·답장할 수 있게
 * 총액·차량·일정·포함/불포함·조건을 모두 넣고, "답장으로 예약"을 안내. 링크는 선택.
 */
function offer_mail_body(array $q, array $offer, array $m, string $link, string $payLink = ''): string
{
    $rows = request_rows($q, $m);
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['offer_intro'] . ' (' . $q['ref'] . ')', ''];
    $usd = usd_text((int) $offer['price']);
    $lines[] = '- ' . $m['offer_total'] . ': ' . krw((int) $offer['price']) . ' (' . $m['vat_included'] . ')' . ($usd !== '' ? ' · ' . fill($m['usd_approx'], ['x' => $usd]) : '');
    $lines[] = '- ' . $m['offer_vehicle'] . ': ' . $offer['vehicle'];
    foreach (['date', 'route', 'ap_return', 'return', 'start', 'places', 'pax'] as $k) {
        if (isset($rows[$m[$k]])) {
            $lines[] = '- ' . $m[$k] . ': ' . $rows[$m[$k]];
        }
    }
    $lines[] = '- ' . $m['offer_valid'] . ': ' . $offer['valid_until'];
    if (!empty($offer['note'])) {
        $lines[] = '';
        $lines[] = $offer['note'];
    }
    $lines[] = '';
    $lines[] = $m['included_offer'] . ' ' . list_join(cost_labels($offer['included'], $m), $m);
    if ($offer['extra']) {
        $lines[] = $m['extra_offer'] . ' ' . list_join(cost_labels($offer['extra'], $m), $m);
    }
    if (!empty($offer['overtime_rate'])) {
        $lines[] = fill($m['overtime_line'], ['x' => krw((int) $offer['overtime_rate'])]);
    }
    $terms = date_terms($q, $m, load_policy());
    if ($terms) {
        $lines[] = '';
        $lines = array_merge($lines, $terms);
    }
    $lines[] = '';
    if ($payLink !== '') {
        // 메일만 보는 고객도 바로 결제 → 예약까지 갈 수 있게. 답장으로 진행하는 길도 그대로 둠
        $lines[] = fill($m['pay_online'], ['link' => $payLink]);
        $lines[] = '';
    }
    $lines[] = $m['offer_reply'];
    $lines[] = '';
    $lines[] = fill($m['online'], ['link' => $link]);
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/** 결제 완료 메일 */
function paid_mail_body(array $q, array $offer, array $m, string $link, array $pay, array $status): string
{
    $rows = request_rows($q, $m);
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['paid_intro'] . ' (' . $q['ref'] . ')', ''];
    $lines[] = '- ' . $m['paid_amount'] . ': ' . krw((int) $pay['amount']) . ' (' . ($m['kind'][$pay['kind']] ?? '') . ')';
    $usd = usd_text((int) $offer['price']);
    $lines[] = '- ' . $m['offer_total'] . ': ' . krw((int) $offer['price']) . ' (' . $m['vat_included'] . ')' . ($usd !== '' ? ' · ' . fill($m['usd_approx'], ['x' => $usd]) : '');
    $lines[] = $status['due'] > 0 ? '- ' . $m['paid_due'] . ': ' . krw((int) $status['due']) : '- ' . $m['paid_full'];
    foreach (['date', 'route', 'start', 'pax'] as $k) {
        if (isset($rows[$m[$k]])) {
            $lines[] = '- ' . $m[$k] . ': ' . $rows[$m[$k]];
        }
    }
    $lines[] = '- ' . $m['offer_vehicle'] . ': ' . $offer['vehicle'];
    if (!empty($pay['receipt_url'])) {
        $lines[] = '- ' . $m['paid_receipt'] . ': ' . $pay['receipt_url'];
    }
    $lines[] = '';
    $lines[] = $m['paid_next'];
    $lines[] = '';
    $lines[] = fill($m['online'], ['link' => $link]);
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/** 예약 거절 메일 (환불 포함) */
function reject_mail_body(array $q, array $m, string $link, int $refunded): string
{
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['reject_intro'] . ' (' . $q['ref'] . ')', ''];
    if ($refunded > 0) {
        $lines[] = fill($m['reject_refund'], ['x' => krw($refunded)]);
        $lines[] = '';
    }
    $lines[] = $m['msg_reply'];
    $lines[] = '';
    $lines[] = fill($m['online'], ['link' => $link]);
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/** 환불 메일 */
function refund_mail_body(array $q, array $m, string $link, int $amount): string
{
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['refund_intro'] . ' (' . $q['ref'] . ')', '',
        '- ' . $m['refund_amount'] . ': ' . krw($amount), '', $m['refund_note'], '', $m['msg_reply'], '', fill($m['online'], ['link' => $link])];
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/** 담당자 답장 알림 메일 */
function message_mail_body(array $q, string $text, array $m, string $link): string
{
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', '[' . $q['ref'] . '] ' . $m['msg_intro'], '', $text, '', $m['msg_reply'], '', fill($m['online'], ['link' => $link])];
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/** 예약 확정 메일 */
function booked_mail_body(array $q, array $offer, array $m, string $link, string $payment = ''): string
{
    $rows = request_rows($q, $m);
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['booked_intro'] . ' (' . $q['ref'] . ')', ''];
    if (isset($rows[$m['date']])) {
        $lines[] = '- ' . $m['date'] . ': ' . $rows[$m['date']];
    }
    if (isset($rows[$m['route']])) {
        $lines[] = '- ' . $m['route'] . ': ' . $rows[$m['route']];
    }
    foreach (['ap_return', 'return', 'start', 'pax'] as $k) {
        if (isset($rows[$m[$k]])) {
            $lines[] = '- ' . $m[$k] . ': ' . $rows[$m[$k]];
        }
    }
    $lines[] = '- ' . $m['offer_vehicle'] . ': ' . $offer['vehicle'];
    $lines[] = '- ' . $m['offer_total'] . ': ' . krw((int) $offer['price']);
    if (!empty($offer['note'])) {
        $lines[] = '';
        $lines[] = $offer['note'];
    }
    $terms = date_terms($q, $m, load_policy());
    if ($payment !== '' || $terms) {
        $lines[] = '';
        if ($payment !== '') {
            $lines[] = $m['payment'] . ' ' . $payment;
        }
        $lines = array_merge($lines, $terms);
    }
    $lines[] = '';
    $lines[] = $m['booked_note'];
    $lines[] = '';
    $lines[] = fill($m['booked_link'], ['link' => $link]);
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}

/**
 * 업체 견적 요청 메일 (한국어). 업체가 사이트에 안 들어와도 답장·카톡만으로 회신할 수 있게
 * 제목에 긴급·유형·인원·날짜, 본문 맨 위에 웹 회신 링크, 맨 아래에 유형별 회신 양식과 우리 연락처.
 */
function operator_request_mail(array $q, string $link, array $config = [], string $partnerLink = ''): array
{
    $f = $q['fields'];
    $date = trip_date($q);
    $days = $date ? days_until($date) : null;
    $urgent = $days !== null && $days >= 0 && $days <= 7 ? '[긴급 D-' . $days . '] ' : '';
    $time = $f['ap_time'] ?? $f['tr_time'] ?? $f['dy_time'] ?? '';
    $subject = $urgent . '[견적 요청] ' . KO['type'][$q['type']]
        . (isset($f['pax']) ? ' ' . $f['pax'] . '명' : '')
        . ($date ? ' · ' . substr(ko_date($date), 5) . ($time ? ' ' . $time : '') : '')
        . ' · ' . $q['ref'];

    $contact = array_filter([
        !empty($config['contact_phone']) ? '전화 ' . $config['contact_phone'] : '',
        !empty($config['contact_kakao']) ? '카카오톡 ' . $config['contact_kakao'] : '',
    ]);
    $lines = [
        '안녕하세요, Korea Bus Charter 입니다. 아래 일정의 전세버스 견적을 부탁드립니다.',
        '',
        '▶ 웹으로 바로 회신 (1분): ' . $link,
        '   또는 아래 양식을 채워서 이 메일에 답장' . ($contact ? '하시거나 ' . implode(' / ', $contact) . '로 보내주세요.' : '해 주세요.'),
    ];
    if ($partnerLink !== '') {
        $lines[] = '▶ 받은 요청·확정 운행 모아보기 (가입 없음): ' . $partnerLink;
    }
    $lines[] = '';
    $lines[] = operator_sheet($q);
    if (!empty($f['mt_itinerary'])) {
        $lines[] = '';
        $lines[] = '[고객 일정 원문]';
        $lines[] = $f['mt_itinerary'];
    }

    // 회신 양식: 유형별로 필요한 줄만
    $form = ['[회신] ' . $q['ref'], '업체명 / 담당자 / 연락처: ', '배차 가능 여부: 가능 / 조건부 (조건: ) / 불가 (사유·대안: )', '차량: 차종 ____ __대 (세단 / 7인승 미니밴 / 9인승 프리미엄 밴 / 15·25인승 미니버스 / 20인승 프리미엄 / 28인승 우등·리무진 / 44·45인승 대형, 섞이면 예: 대형 1대 + 25인승 1대)', '총액: ______원 (부가세 포함 / 별도)'];
    switch ($q['type']) {
        case 'airport':
            $form[] = '포함 (O/X): 톨비 _ 주차비 _ 유류비 _';
            $form[] = '공항 무료 대기 __분 / 심야·새벽 할증: ';
            break;
        case 'transfer':
            $form[] = '포함 (O/X): 톨비 _ 주차비 _ 유류비 _';
            $form[] = '대기 요금 (대기가 있으면): ';
            break;
        case 'day':
            $form[] = '포함 (O/X): 톨비 _ 주차비 _ 유류비 _';
            $form[] = '기본 __시간 / 초과 시간당 ______원';
            break;
        default:
            $form[] = '포함 (O/X): 톨비 _ 주차비 _ 유류비 _ 기사 식대 _ 기사 숙박 _';
            $form[] = '1일 기본 __시간 / 초과 시간당 ______원';
    }
    $form[] = '견적 유효기간: ';
    $form[] = '가정한 것 (예: 1인 1캐리어): ';

    $lines = array_merge($lines, ['', '────────────────────', '아래를 복사해 채워주세요 (카톡에 그대로 붙여넣어도 됩니다)', ''], $form, ['────────────────────', '', 'Korea Bus Charter' . ($contact ? ' · ' . implode(' · ', $contact) : '')]);
    return [$subject, implode("\n", $lines)];
}

/**
 * 업체 확정 메일 (한국어). 운행 내용·현장 연락처·확정 금액을 담고,
 * 배차 정보(차량번호·기사)는 답장이나 업체 페이지로 받음
 */
function operator_confirm_mail(array $q, array $offer, ?array $op, string $partnerLink, array $config = []): array
{
    $f = $q['fields'];
    $date = trip_date($q);
    $subject = '[배차 확정] ' . KO['type'][$q['type']] . ($date ? ' · ' . substr(ko_date($date), 5) : '') . ' · ' . $q['ref'];
    // 요청서에서 견적용 블록(머리·상태·차종·회신 요청)은 빼고 운행 내용만
    $sheet = "[운행 내용] " . $q['ref'] . "\n" . operator_sheet($q, false);
    $o = $op['fields'] ?? [];
    $lines = ['안녕하세요, Korea Bus Charter 입니다. 아래 운행을 확정합니다.', ''];
    if ($o) {
        $lines[] = '- 업체: ' . $o['company'];
        $lines[] = '- 차량: ' . ($o['vehicle_type'] === 'other' ? '기타 차종' : vehicle_name($o['vehicle_type'])) . ' ' . $o['vehicle_count'] . '대'
            . (isset($o['vehicle_mix']) ? ' (' . $o['vehicle_mix'] . ')' : '');
    }
    if (!empty($offer['operator_price'])) {
        $lines[] = '- 확정 금액: ' . number_format((int) $offer['operator_price']) . '원 (' . (!empty($offer['operator_vat_included']) ? '부가세 포함' : '부가세 별도') . ', 보내주신 견적 기준)';
    }
    $lines[] = '';
    $lines[] = $sheet;
    $lines[] = '';
    $lines[] = '[현장 연락처] ' . $f['name'] . (trim(($f['phone_cc'] ?? '') . ($f['phone'] ?? '')) !== '' ? ' · ' . trim(($f['phone_cc'] ?? '') . ' ' . ($f['phone'] ?? '')) : ' · 전화번호 없음 (당일 연락은 저희를 통해 주세요)');
    $lines[] = '  운행 연락 목적으로만 사용해 주세요. 결제·일정 변경은 저희를 통해 진행합니다.';
    $lines[] = '';
    $lines[] = '▶ 출발 전날까지 배차 정보를 보내주세요 (차량번호 · 기사 이름 · 기사 연락처)';
    $lines[] = '   웹: ' . $partnerLink;
    $lines[] = '   또는 이 메일에 답장: 차량번호 ____ / 기사 ____ / 연락처 ____';
    $contact = array_filter([
        !empty($config['contact_phone']) ? '전화 ' . $config['contact_phone'] : '',
        !empty($config['contact_kakao']) ? '카카오톡 ' . $config['contact_kakao'] : '',
    ]);
    $lines[] = '';
    $lines[] = '차량 변경·지연·사고 등은 바로 알려주세요.';
    $lines[] = 'Korea Bus Charter' . ($contact ? ' · ' . implode(' · ', $contact) : '');
    return [$subject, implode("\n", $lines)];
}

/** 업체 페이지 링크 다시 보내기 */
function partner_link_mail(string $link): array
{
    return ['[Korea Bus Charter] 업체 페이지 링크', implode("\n", [
        '안녕하세요, Korea Bus Charter 입니다.',
        '',
        '요청드린 견적과 확정된 운행을 아래 링크에서 확인하실 수 있습니다. 가입·비밀번호 없이 열립니다.',
        '',
        $link,
        '',
        '이 링크는 이 메일 주소 전용입니다. 다른 분께 전달하지 마세요.',
        '요청하지 않으셨다면 이 메일은 무시하셔도 됩니다.',
        '',
        'Korea Bus Charter',
    ])];
}

/** 고객 수락 확인 메일 (고객 손에 남는 기록) */
function accepted_mail_body(array $q, array $offer, array $m, string $link): string
{
    $rows = request_rows($q, $m);
    $lines = [fill($m['hello'], ['name' => $q['fields']['name']]), '', $m['accepted_intro'] . ' (' . $q['ref'] . ')', ''];
    foreach (['date', 'route', 'ap_return', 'return', 'start', 'pax'] as $k) {
        if (isset($rows[$m[$k]])) {
            $lines[] = '- ' . $m[$k] . ': ' . $rows[$m[$k]];
        }
    }
    $lines[] = '- ' . $m['offer_vehicle'] . ': ' . $offer['vehicle'];
    $usd = usd_text((int) $offer['price']);
    $lines[] = '- ' . $m['offer_total'] . ': ' . krw((int) $offer['price']) . ' (' . $m['vat_included'] . ')' . ($usd !== '' ? ' · ' . fill($m['usd_approx'], ['x' => $usd]) : '');
    $lines = array_merge($lines, ['', $m['accepted_next'], '', $m['booked_note'], '', fill($m['online'], ['link' => $link])]);
    return implode("\n", array_merge($lines, ['', 'Korea Bus Charter', 'https://koreabuscharter.com']));
}
