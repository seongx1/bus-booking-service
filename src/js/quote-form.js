/**
 * 견적 요청 폼 (4개 언어 공통)
 * - 서비스 유형 카드 → 유형별 입력 화면
 * - 공항·1회 이동·하루 대절: 짧은 폼 / 여러 날 대절: 자유 입력 + 실시간 체크리스트
 * - 인원·짐 기준 추천 차종 표시
 * - quote-submit.php 로 구조화된 JSON 전송 (Slack·확인 메일은 서버에서 생성)
 * JS가 꺼져 있으면 HTML의 기본 폼이 그대로 quote-submit.php 로 전송됩니다.
 */
(function () {
    'use strict';

    const I18N = {
        en: {
            ap_other_name: 'Airport or port name', sent_to: 'Sent to: {email}', err_fields: 'Please check: {f}', seats_note: '45-seater = 44 passengers', or_alt: 'or {a}',
            mt_start: 'Start date', mt_end: 'End date', zone_pick: 'Area', zone_other: 'Other / not listed', std_price: 'Standard price', price_hint: 'Enter date, passengers and location to see the price instantly', book_pay: 'Book & pay · {x}', book_req: 'Request booking · {x}', price_note: 'VAT, fuel, tolls, parking and driver included', sur_weekend: 'weekend', sur_holiday: 'public holiday', sur_shoulder: 'shoulder season', sur_peak: 'peak season', sur_super: 'top peak season', sur: '+{p}% {l}', km: '{n} km', r_date: 'Trips within 48 hours need a vehicle check, so we will send you a quote instead.', r_vehicles: 'For 3 or more vehicles we prepare a custom quote.', r_zone: 'Select a location from the list to see the price instantly.', r_island: 'Trips between Jeju and the mainland get a custom quote.', r_split: 'Separate arrivals get a custom quote.', r_wait: 'Same-day return with waiting gets a custom quote (or choose Day hire).', r_price: 'We will send you a quote for this request.', usd_line: '≈ {x} (today\'s rate, charged in KRW)', est_price: 'Estimated price', est_note: 'Estimate based on {a}. Enter your details for the exact price.', as_date: 'a weekday', as_pax: '1 passenger', as_place: 'Seoul', from_note: 'Choose the pick-up and drop-off locations to see the price.', more_info: 'More details (optional): carry-on & golf bags, special items, company name', notes_ph: 'e.g. English-speaking guide, 2 child seats, 1 wheelchair user, invoice for our company', date_ph: 'Select a date', mt_dates: 'Travel dates', range_ph: 'Select start and end dates', range_hint_start: 'Select your start date', range_hint_end: 'Now select your end date', range_end: 'end date?', range_clear: 'Clear', range_done: 'Done', range_nights: '{n} nights / {d} days', range_day: 'Day trip (1 day)', prev_month: 'Previous month', next_month: 'Next month', lug: 'Luggage', lug_pick: 'Select', lug_none: 'No luggage', lug_one: 'About 1 suitcase each', lug_many: 'Lots / special items', lug_assumed: 'assuming 1 suitcase each',
            ok_view: 'View my request',
            legend_req: 'Required', optional: 'optional',
            not_sure: 'Not sure? Just tell us what you need →',
            other_label: 'Tell us what you need', other_ph: 'Dates, number of people, where you want to go, anything else. We will help you plan.',
            add_stop: '+ Add a stop (optional)', stop: 'Stop', wait: 'The vehicle should wait on-site until the return trip',
            org_name: 'Company / group name',
            large_title: 'Large group (3+ buses)', large_desc: 'A coordinator will plan the details with you. Feel free to add your event name or how the buses should run.',
            large_ph: 'e.g. Pilgrimage group, 3 buses leaving together every morning',
            policy_inc: 'Included', policy_ext: 'Not included',
            c_vehicle: 'vehicle', c_driver: 'driver', c_fuel: 'fuel', c_tolls: 'tolls', c_parking: 'parking', c_insurance: 'insurance', c_vat: 'VAT',
            c_driver_meals: "driver's meals", c_driver_lodging: "driver's accommodation", c_overtime: 'extra hours', c_entrance_fees: 'entrance fees', c_guide: 'guide',
            step_type: 'What kind of trip?',
            type_airport: 'Airport transfer', type_airport_desc: 'Pickup / drop-off',
            type_transfer: 'Point-to-point', type_transfer_desc: 'One-way or return',
            type_day: 'Day charter', type_day_desc: 'Hourly / sightseeing',
            type_multi: 'Multi-day charter', type_multi_desc: 'Tours, events, shuttles',
            direction: 'Direction', dir_pickup: 'Arrival: airport → hotel', dir_dropoff: 'Departure: hotel → airport', dir_both: 'Both arrival and departure',
            airport: 'Airport / port',
            ap_icn1: 'Incheon Airport T1 (ICN)', ap_icn2: 'Incheon Airport T2 (ICN)', ap_gmp: 'Gimpo Airport (GMP)',
            ap_pus: 'Gimhae Airport, Busan (PUS)', ap_cju: 'Jeju Airport (CJU)', ap_port: 'Incheon Cruise Terminal', ap_other: 'Other / not sure',
            date: 'Date', arrival_time: 'Flight arrival time', departure_time: 'Flight departure time',
            flight: 'Flight number', flight_ph: 'e.g. KE646',
            place_dest: 'Drop-off: hotel name or address', place_pickup: 'Pickup: hotel name or address', place_ph: 'e.g. Lotte Hotel Seoul, Myeongdong',
            return_heading: 'Departure (back to the airport)',
            split: 'Our group arrives on different flights',
            split_ph: 'e.g. 10 people on KE646 at 20:30, 2 people on OZ102 at 23:30',
            from: 'From', to: 'To', from_ph: 'Hotel, address or place', time: 'Pickup time',
            roundtrip: 'I also need a return trip', return_date: 'Return date', return_time: 'Return pickup time',
            start_time: 'Start time', hours: 'Hours needed', hours_n: 'About {n} hours', hours_12: '12+ hours',
            start_place: 'Start location (hotel / address)', places: 'Places to visit', places_ph: 'e.g. Nami Island, Petite France, Gangchon Rail Bike',
            itinerary: 'Your itinerary',
            itinerary_ph: 'Paste or type your plan. For example:\n\nOct 17 – arrive ICN 08:50 (KE646), 15 people, 15 suitcases → hotel in Myeongdong\nOct 18 – Seoul sightseeing 09:00–18:00\nOct 19 – Nami Island day trip\nOct 21 – hotel → ICN at 13:00',
            checklist: 'Helpful for an accurate quote',
            chk_date: 'Travel dates', chk_pax: 'Number of passengers', chk_stay: 'Hotel or city you stay in', chk_time: 'Start times or hours per day', chk_luggage: 'Luggage (or "no luggage")',
            pax: 'Passengers', bags_large: 'Large suitcases', bags_carry: 'Carry-on bags', golf: 'Golf bags',
            special: 'Other items', sp_sports: 'Sports equipment', sp_ski: 'Ski / snowboard', sp_stroller: 'Stroller',
            notes: 'Anything else?',
            contact: 'Your contact details', name: 'Name', email: 'Email', phone: 'Phone', cc_select: 'Code',
            vehicle: 'Suggested vehicle', vehicle_note: 'Estimate only. We confirm the vehicle in your quote.',
            submit: 'Get Quote', sending: 'Sending...',
            ok_title: 'Request received!', ok_ref: 'Reference number',
            ok_mail: 'We sent a confirmation to your email. To add or change details, simply reply to that email. No need to submit again.',
            ok_nomail: 'We will contact you soon. Please keep this reference number. No need to submit again.',
            ok_again: 'Send another request',
            err: 'Sending failed. Please try again or email us at info@koreabuscharter.com.',
            err_rate: 'Too many requests. Please wait a few minutes and try again.',
            v_sedan: 'Sedan with driver', v_van7: '7-seat minivan', v_van9: '9-seat premium van', v_mini15: '15-seat minibus',
            v_prem20: '20-seat premium bus', v_mini25: '25-seat minibus', v_limo28: '28-seat luxury (limousine) coach', v_bus45: '45-seat coach',
            veh_pick: 'Prefer a specific vehicle? (optional)', veh_auto: 'Use your suggestion', veh_max: 'up to {n} passengers',
            vehicle_chosen: 'Your vehicle', veh_need_pax: 'Enter the number of passengers to see a suggestion'
        },
        ko: {
            ap_other_name: '공항·항만 이름', sent_to: '보낸 주소: {email}', err_fields: '확인해 주세요: {f}', seats_note: '45인승 = 승객 44명', or_alt: '또는 {a}',
            mt_start: '시작일', mt_end: '종료일', zone_pick: '지역', zone_other: '기타 / 목록에 없음', std_price: '표준 요금', price_hint: '날짜·인원·위치를 입력하면 요금이 바로 나옵니다', book_pay: '예약하고 결제하기 · {x}', book_req: '예약 요청 · {x}', price_note: '부가세·유류비·톨비·주차비·기사 포함', sur_weekend: '주말', sur_holiday: '공휴일', sur_shoulder: '준성수기', sur_peak: '성수기', sur_super: '극성수기', sur: '{l} +{p}%', km: '{n}km', r_date: '출발 48시간 이내는 배차 확인이 필요해 견적으로 안내드립니다.', r_vehicles: '차량 3대 이상은 맞춤 견적으로 안내드립니다.', r_zone: '목록에서 위치를 고르시면 요금이 바로 나옵니다.', r_island: '제주 ↔ 육지 이동은 맞춤 견적으로 안내드립니다.', r_split: '일행이 따로 도착하면 맞춤 견적으로 안내드립니다.', r_wait: '현장에서 기다렸다 돌아오는 일정은 견적으로 안내드립니다 (하루 대절도 확인해 보세요).', r_price: '이 요청은 견적으로 안내드립니다.', usd_line: '약 {x} (오늘 환율 기준 · 결제는 원화)', est_price: '예상 요금', est_note: '{a} 기준 예상가입니다. 정보를 넣으면 정확한 요금이 나옵니다.', as_date: '평일', as_pax: '1명', as_place: '서울', from_note: '출발지·도착지를 고르면 요금이 바로 나옵니다.', more_info: '추가 정보 (선택): 기내용 가방·골프백, 특수 짐, 회사·단체명', notes_ph: '예: 영어 가이드 필요, 유아 카시트 2개, 휠체어 이용자 1명, 회사 세금계산서·인보이스 필요', date_ph: '날짜 선택', mt_dates: '여행 기간', range_ph: '시작일과 종료일을 선택하세요', range_hint_start: '시작일을 선택하세요', range_hint_end: '종료일을 선택하세요', range_end: '종료일 선택', range_clear: '초기화', range_done: '완료', range_nights: '{n}박 {d}일', range_day: '당일 (1일)', prev_month: '이전 달', next_month: '다음 달', lug: '짐', lug_pick: '선택', lug_none: '짐 없음', lug_one: '1인 캐리어 1개 정도', lug_many: '많음·특수 짐', lug_assumed: '1인 캐리어 1개 가정',
            ok_view: '내 요청 보기',
            legend_req: '필수 입력', optional: '선택',
            not_sure: '잘 모르겠어요. 자유롭게 적을게요 →',
            other_label: '필요하신 내용을 적어주세요', other_ph: '날짜, 인원, 가고 싶은 곳 등 무엇이든 적어주세요. 일정 짜는 것부터 도와드립니다.',
            add_stop: '+ 경유지 추가 (선택)', stop: '경유지', wait: '복귀할 때까지 차량이 현장에서 대기해야 해요',
            org_name: '회사 / 단체명',
            large_title: '대형 단체 (버스 3대 이상)', large_desc: '담당자가 세부 운영을 함께 계획해 드립니다. 행사명이나 차량 운영 방식을 적어주시면 더 빠릅니다.',
            large_ph: '예: 성지순례 단체, 매일 아침 3대 동시 출발',
            policy_inc: '포함', policy_ext: '불포함',
            c_vehicle: '차량', c_driver: '기사', c_fuel: '유류비', c_tolls: '톨비', c_parking: '주차비', c_insurance: '보험', c_vat: '부가세',
            c_driver_meals: '기사 식대', c_driver_lodging: '기사 숙박', c_overtime: '초과 시간', c_entrance_fees: '입장료', c_guide: '가이드',
            step_type: '어떤 이동이 필요하세요?',
            type_airport: '공항 픽업·샌딩', type_airport_desc: '공항 ↔ 숙소',
            type_transfer: '1회 이동', type_transfer_desc: '편도 또는 왕복',
            type_day: '하루 대절', type_day_desc: '시간제 · 관광',
            type_multi: '여러 날 대절', type_multi_desc: '투어 · 행사 · 셔틀',
            direction: '방향', dir_pickup: '도착: 공항 → 숙소', dir_dropoff: '출국: 숙소 → 공항', dir_both: '도착·출국 모두',
            airport: '공항 / 항만',
            ap_icn1: '인천공항 T1', ap_icn2: '인천공항 T2', ap_gmp: '김포공항',
            ap_pus: '김해공항 (부산)', ap_cju: '제주공항', ap_port: '인천 크루즈터미널', ap_other: '기타 / 모름',
            date: '날짜', arrival_time: '항공편 도착 시간', departure_time: '항공편 출발 시간',
            flight: '편명', flight_ph: '예: KE646',
            place_dest: '하차: 숙소 이름 또는 주소', place_pickup: '픽업: 숙소 이름 또는 주소', place_ph: '예: 롯데호텔 서울, 명동',
            return_heading: '출국 (공항으로)',
            split: '일행이 서로 다른 항공편으로 도착해요',
            split_ph: '예: KE646 20:30 도착 10명, OZ102 23:30 도착 2명',
            from: '출발지', to: '도착지', from_ph: '숙소, 주소 또는 장소', time: '픽업 시간',
            roundtrip: '돌아오는 차량도 필요해요 (왕복)', return_date: '복귀 날짜', return_time: '복귀 픽업 시간',
            start_time: '시작 시간', hours: '이용 시간', hours_n: '약 {n}시간', hours_12: '12시간 이상',
            start_place: '출발 장소 (숙소 / 주소)', places: '방문할 곳', places_ph: '예: 남이섬, 쁘띠프랑스, 강촌 레일바이크',
            itinerary: '일정',
            itinerary_ph: '일정을 자유롭게 적거나 붙여넣어 주세요. 예:\n\n10/17 인천공항 08:50 도착 (KE646), 15명, 캐리어 15개 → 명동 호텔\n10/18 서울 관광 09:00~18:00\n10/19 남이섬 당일\n10/21 호텔 → 인천공항 13:00',
            checklist: '정확한 견적에 필요한 정보',
            chk_date: '여행 날짜', chk_pax: '인원', chk_stay: '숙소 또는 머무는 도시', chk_time: '하루 시작 시간 또는 이용 시간', chk_luggage: '짐 (없으면 "짐 없음")',
            pax: '인원', bags_large: '대형 캐리어', bags_carry: '기내용 가방', golf: '골프백',
            special: '기타 짐', sp_sports: '스포츠 장비', sp_ski: '스키 / 스노보드', sp_stroller: '유모차',
            notes: '기타 요청사항',
            contact: '연락처', name: '이름', email: '이메일', phone: '전화번호', cc_select: '국가번호',
            vehicle: '추천 차량', vehicle_note: '참고용 추천입니다. 최종 차량은 견적에서 확정합니다.',
            submit: '견적 요청', sending: '전송 중...',
            ok_title: '견적 요청이 접수되었습니다!', ok_ref: '접수번호',
            ok_mail: '확인 메일을 보내드렸습니다. 내용을 추가하거나 바꾸려면 그 메일에 답장만 해주세요. 다시 제출하지 않으셔도 됩니다.',
            ok_nomail: '곧 연락드리겠습니다. 접수번호를 보관해 주세요. 다시 제출하지 않으셔도 됩니다.',
            ok_again: '다른 견적 요청하기',
            err: '전송에 실패했습니다. 다시 시도하시거나 info@koreabuscharter.com 으로 메일 주세요.',
            err_rate: '요청이 너무 많습니다. 몇 분 후 다시 시도해 주세요.',
            v_sedan: '기사 포함 세단', v_van7: '7인승 미니밴', v_van9: '9인승 프리미엄 밴', v_mini15: '15인승 미니버스',
            v_prem20: '20인승 프리미엄 버스', v_mini25: '25인승 미니버스', v_limo28: '28인승 우등·리무진 버스', v_bus45: '44·45인승 대형버스',
            veh_pick: '원하는 차량이 있으면 고르세요 (선택)', veh_auto: '추천대로', veh_max: '최대 {n}명',
            vehicle_chosen: '선택한 차량', veh_need_pax: '인원을 입력하면 차량을 추천해 드립니다'
        },
        ja: {
            ap_other_name: '空港・港の名前', sent_to: '送信先：{email}', err_fields: 'ご確認ください：{f}', seats_note: '45人乗り = 乗客44名', or_alt: 'または {a}',
            mt_start: '開始日', mt_end: '終了日', zone_pick: 'エリア', zone_other: 'その他・一覧にない', std_price: '標準料金', price_hint: '日付・人数・場所を入力すると料金がすぐ表示されます', book_pay: '予約して支払う · {x}', book_req: '予約リクエスト · {x}', price_note: '税・燃料費・高速料金・駐車料金・ドライバー込み', sur_weekend: '週末', sur_holiday: '祝日', sur_shoulder: '準繁忙期', sur_peak: '繁忙期', sur_super: '最繁忙期', sur: '{l} +{p}%', km: '{n}km', r_date: '出発48時間以内は車両確認が必要なため、お見積りでご案内します。', r_vehicles: '3台以上はお見積りでご案内します。', r_zone: '一覧から場所を選ぶと料金がすぐ表示されます。', r_island: '済州と本土間の移動はお見積りでご案内します。', r_split: '別々のご到着はお見積りでご案内します。', r_wait: '現地で待機して戻る日程はお見積りでご案内します（1日貸切もご確認ください）。', r_price: 'このご依頼はお見積りでご案内します。', usd_line: '約{x}（本日のレート・お支払いはウォン）', est_price: '予想料金', est_note: '{a}基準の予想料金です。情報を入力すると正確な料金が表示されます。', as_date: '平日', as_pax: '1名', as_place: 'ソウル', from_note: '出発地・到着地を選ぶと料金がすぐ表示されます。', more_info: '追加情報（任意）：機内持ち込み荷物・ゴルフバッグ、特殊な荷物、会社・団体名', notes_ph: '例：英語ガイド希望、チャイルドシート2台、車いす利用者1名、会社宛て請求書が必要', date_ph: '日付を選択', mt_dates: 'ご旅行期間', range_ph: '開始日と終了日を選択してください', range_hint_start: '開始日を選択してください', range_hint_end: '終了日を選択してください', range_end: '終了日を選択', range_clear: 'クリア', range_done: '完了', range_nights: '{n}泊{d}日', range_day: '日帰り（1日）', prev_month: '前の月', next_month: '次の月', lug: '荷物', lug_pick: '選択', lug_none: '荷物なし', lug_one: '1人スーツケース1個程度', lug_many: '多め・特殊な荷物', lug_assumed: '1人スーツケース1個と仮定',
            ok_view: 'ご依頼内容を見る',
            legend_req: '必須項目', optional: '任意',
            not_sure: 'よく分からない場合は自由に入力 →',
            other_label: 'ご希望内容をご記入ください', other_ph: '日程、人数、行きたい場所など何でもご記入ください。行程づくりからお手伝いします。',
            add_stop: '+ 経由地を追加（任意）', stop: '経由地', wait: '帰りまで車両に現地で待機してほしい',
            org_name: '会社 / 団体名',
            large_title: '大型団体（バス3台以上）', large_desc: '担当者が運行の詳細を一緒に計画します。イベント名や運行方法をご記入いただくとスムーズです。',
            large_ph: '例：巡礼団体、毎朝3台同時出発',
            policy_inc: '含まれるもの', policy_ext: '含まれないもの',
            c_vehicle: '車両', c_driver: 'ドライバー', c_fuel: '燃料費', c_tolls: '高速料金', c_parking: '駐車料金', c_insurance: '保険', c_vat: '付加価値税',
            c_driver_meals: 'ドライバー食事代', c_driver_lodging: 'ドライバー宿泊費', c_overtime: '超過時間', c_entrance_fees: '入場料', c_guide: 'ガイド',
            step_type: 'ご希望の移動は？',
            type_airport: '空港送迎', type_airport_desc: '空港 ↔ ホテル',
            type_transfer: '区間移動', type_transfer_desc: '片道・往復',
            type_day: '1日貸切', type_day_desc: '時間制・観光',
            type_multi: '複数日貸切', type_multi_desc: 'ツアー・イベント・シャトル',
            direction: '方向', dir_pickup: '到着：空港 → ホテル', dir_dropoff: '出発：ホテル → 空港', dir_both: '到着・出発の両方',
            airport: '空港 / 港',
            ap_icn1: '仁川空港 T1 (ICN)', ap_icn2: '仁川空港 T2 (ICN)', ap_gmp: '金浦空港 (GMP)',
            ap_pus: '金海空港・釜山 (PUS)', ap_cju: '済州空港 (CJU)', ap_port: '仁川クルーズターミナル', ap_other: 'その他 / 未定',
            date: '日付', arrival_time: '便の到着時刻', departure_time: '便の出発時刻',
            flight: '便名', flight_ph: '例：KE704',
            place_dest: '降車：ホテル名または住所', place_pickup: '乗車：ホテル名または住所', place_ph: '例：ロッテホテルソウル、明洞',
            return_heading: '出発（空港へ）',
            split: 'グループが別々の便で到着します',
            split_ph: '例：KE704 20:30着 10名、OZ102 23:30着 2名',
            from: '出発地', to: '目的地', from_ph: 'ホテル、住所または場所', time: '乗車時刻',
            roundtrip: '帰りの便も必要', return_date: '帰りの日付', return_time: '帰りの乗車時刻',
            start_time: '開始時刻', hours: '利用時間', hours_n: '約{n}時間', hours_12: '12時間以上',
            start_place: '出発場所（ホテル / 住所）', places: '訪問先', places_ph: '例：南怡島、プチフランス',
            itinerary: '旅程',
            itinerary_ph: '旅程を自由に入力または貼り付けてください。例：\n\n10/17 仁川空港 08:50着 (KE704)、15名、スーツケース15個 → 明洞のホテル\n10/18 ソウル観光 09:00〜18:00\n10/19 南怡島日帰り\n10/21 ホテル → 仁川空港 13:00',
            checklist: '正確なお見積りに必要な情報',
            chk_date: '旅行日', chk_pax: '人数', chk_stay: '宿泊ホテルまたは都市', chk_time: '1日の開始時刻または利用時間', chk_luggage: '荷物（なければ「荷物なし」）',
            pax: '人数', bags_large: '大型スーツケース', bags_carry: '機内持ち込みバッグ', golf: 'ゴルフバッグ',
            special: 'その他の荷物', sp_sports: 'スポーツ用品', sp_ski: 'スキー / スノーボード', sp_stroller: 'ベビーカー',
            notes: 'その他のご要望',
            contact: 'ご連絡先', name: 'お名前', email: 'メールアドレス', phone: '電話番号', cc_select: '国番号',
            vehicle: 'おすすめ車両', vehicle_note: '目安です。車両はお見積りで確定します。',
            submit: '見積もりを依頼', sending: '送信中...',
            ok_title: 'お見積り依頼を受け付けました！', ok_ref: '受付番号',
            ok_mail: '確認メールをお送りしました。内容の追加・変更はそのメールに返信するだけでOKです。再送信は不要です。',
            ok_nomail: 'まもなくご連絡します。受付番号を保管してください。再送信は不要です。',
            ok_again: '別の見積もりを依頼',
            err: '送信に失敗しました。もう一度お試しいただくか、info@koreabuscharter.com までメールしてください。',
            err_rate: 'リクエストが多すぎます。数分後にもう一度お試しください。',
            v_sedan: 'ドライバー付きセダン', v_van7: '7人乗りミニバン', v_van9: '9人乗りプレミアムバン', v_mini15: '15人乗りマイクロバス',
            v_prem20: '20人乗りプレミアムバス', v_mini25: '25人乗りマイクロバス', v_limo28: '28人乗りデラックス（リムジン）バス', v_bus45: '45人乗り大型バス',
            veh_pick: 'ご希望の車両があればお選びください（任意）', veh_auto: 'おすすめのまま', veh_max: '最大{n}名',
            vehicle_chosen: 'ご希望の車両', veh_need_pax: '人数を入力するとおすすめ車両を表示します'
        },
        zh: {
            ap_other_name: '机场或港口名称', sent_to: '已发送至：{email}', err_fields: '请检查：{f}', seats_note: '45座 = 乘客44人', or_alt: '或 {a}',
            mt_start: '开始日期', mt_end: '结束日期', zone_pick: '区域', zone_other: '其他/不在列表中', std_price: '标准价格', price_hint: '输入日期、人数和地点即可立即查看价格', book_pay: '预订并付款 · {x}', book_req: '提交预订 · {x}', price_note: '含增值税、燃油费、高速费、停车费及司机', sur_weekend: '周末', sur_holiday: '公休日', sur_shoulder: '平旺季', sur_peak: '旺季', sur_super: '超旺季', sur: '{l} +{p}%', km: '{n}公里', r_date: '48小时内出发需要确认车辆，我们将为您报价。', r_vehicles: '3辆及以上车辆将为您定制报价。', r_zone: '从列表中选择地点即可立即查看价格。', r_island: '济州与陆地之间的行程将为您定制报价。', r_split: '分开抵达将为您定制报价。', r_wait: '当天等候并返回的行程将为您报价（也可选择包车一天）。', r_price: '此请求将为您报价。', usd_line: '约{x}（今日汇率 · 以韩元付款）', est_price: '预估价格', est_note: '以{a}为准的预估价格，填写信息后显示准确价格。', as_date: '工作日', as_pax: '1人', as_place: '首尔', from_note: '选择出发地和目的地即可查看价格。', more_info: '更多信息（可选）：随身行李·高尔夫球包、特殊物品、公司/团体名称', notes_ph: '例如：需要英语导游、2个儿童座椅、1位轮椅乘客、需要公司发票', date_ph: '选择日期', mt_dates: '行程日期', range_ph: '请选择开始和结束日期', range_hint_start: '请选择开始日期', range_hint_end: '请选择结束日期', range_end: '选择结束日期', range_clear: '清除', range_done: '完成', range_nights: '{d}天{n}晚', range_day: '一日游（1天）', prev_month: '上个月', next_month: '下个月', lug: '行李', lug_pick: '请选择', lug_none: '无行李', lug_one: '每人约1个行李箱', lug_many: '较多/特殊物品', lug_assumed: '按每人1个行李箱估算',
            ok_view: '查看我的请求',
            legend_req: '必填项', optional: '选填',
            not_sure: '不确定？直接告诉我们您的需求 →',
            other_label: '请告诉我们您的需求', other_ph: '日期、人数、想去的地方等都可以写。我们可以帮您规划行程。',
            add_stop: '+ 添加途经点（选填）', stop: '途经点', wait: '车辆需在现场等候至回程',
            org_name: '公司 / 团体名称',
            large_title: '大型团体（3 辆以上巴士）', large_desc: '专人会与您一起规划细节。可填写活动名称或用车方式。',
            large_ph: '例如：朝圣团，每天早上 3 辆车同时出发',
            policy_inc: '包含', policy_ext: '不包含',
            c_vehicle: '车辆', c_driver: '司机', c_fuel: '燃油费', c_tolls: '高速费', c_parking: '停车费', c_insurance: '保险', c_vat: '增值税',
            c_driver_meals: '司机餐费', c_driver_lodging: '司机住宿', c_overtime: '超时费用', c_entrance_fees: '门票', c_guide: '导游',
            step_type: '您需要哪种用车？',
            type_airport: '机场接送', type_airport_desc: '机场 ↔ 酒店',
            type_transfer: '点对点用车', type_transfer_desc: '单程或往返',
            type_day: '包车一天', type_day_desc: '按小时 · 观光',
            type_multi: '多日包车', type_multi_desc: '旅游 · 活动 · 班车',
            direction: '方向', dir_pickup: '抵达：机场 → 酒店', dir_dropoff: '离境：酒店 → 机场', dir_both: '抵达和离境都需要',
            airport: '机场 / 港口',
            ap_icn1: '仁川机场 T1 (ICN)', ap_icn2: '仁川机场 T2 (ICN)', ap_gmp: '金浦机场 (GMP)',
            ap_pus: '金海机场·釜山 (PUS)', ap_cju: '济州机场 (CJU)', ap_port: '仁川邮轮码头', ap_other: '其他 / 不确定',
            date: '日期', arrival_time: '航班抵达时间', departure_time: '航班起飞时间',
            flight: '航班号', flight_ph: '例如：KE806',
            place_dest: '下车：酒店名称或地址', place_pickup: '上车：酒店名称或地址', place_ph: '例如：首尔乐天酒店，明洞',
            return_heading: '离境（返回机场）',
            split: '团员分乘不同航班抵达',
            split_ph: '例如：KE806 20:30 抵达 10 人，OZ102 23:30 抵达 2 人',
            from: '出发地', to: '目的地', from_ph: '酒店、地址或地点', time: '上车时间',
            roundtrip: '还需要回程', return_date: '回程日期', return_time: '回程上车时间',
            start_time: '开始时间', hours: '用车时长', hours_n: '约 {n} 小时', hours_12: '12 小时以上',
            start_place: '出发地点（酒店 / 地址）', places: '想去的地方', places_ph: '例如：南怡岛、小法国村',
            itinerary: '行程',
            itinerary_ph: '请填写或粘贴您的行程，例如：\n\n10/17 08:50 抵达仁川机场 (KE806)，15 人，15 个行李箱 → 明洞酒店\n10/18 首尔观光 09:00–18:00\n10/19 南怡岛一日游\n10/21 酒店 → 仁川机场 13:00',
            checklist: '准确报价需要的信息',
            chk_date: '出行日期', chk_pax: '人数', chk_stay: '入住酒店或城市', chk_time: '每天的开始时间或用车时长', chk_luggage: '行李（没有请写“无行李”）',
            pax: '人数', bags_large: '大行李箱', bags_carry: '登机箱 / 小包', golf: '高尔夫球包',
            special: '其他物品', sp_sports: '运动器材', sp_ski: '滑雪板', sp_stroller: '婴儿车',
            notes: '其他要求',
            contact: '联系方式', name: '姓名', email: '电子邮箱', phone: '电话', cc_select: '国家代码',
            vehicle: '推荐车型', vehicle_note: '仅供参考，最终车型以报价为准。',
            submit: '获取报价', sending: '发送中...',
            ok_title: '已收到您的报价请求！', ok_ref: '受理编号',
            ok_mail: '确认邮件已发送到您的邮箱。如需补充或修改，直接回复该邮件即可，无需重新提交。',
            ok_nomail: '我们会尽快联系您。请保存受理编号，无需重新提交。',
            ok_again: '提交新的请求',
            err: '发送失败。请重试或发送邮件至 info@koreabuscharter.com。',
            err_rate: '请求过多，请几分钟后再试。',
            v_sedan: '带司机轿车', v_van7: '7座商务车', v_van9: '9座豪华商务车', v_mini15: '15座中巴',
            v_prem20: '20座豪华巴士', v_mini25: '25座中巴', v_limo28: '28座豪华大巴', v_bus45: '45座大巴',
            veh_pick: '如有想要的车型请选择（可选）', veh_auto: '按推荐', veh_max: '最多{n}人',
            vehicle_chosen: '您选择的车型', veh_need_pax: '输入人数后为您推荐车型'
        }
    };

    // 국가번호 (문의가 많았던 국가 위주)
    const COUNTRY_CODES = [
        ['KR', '+82'], ['US', '+1'], ['MY', '+60'], ['SG', '+65'], ['TH', '+66'], ['ID', '+62'], ['PH', '+63'],
        ['VN', '+84'], ['JP', '+81'], ['CN', '+86'], ['HK', '+852'], ['TW', '+886'], ['IN', '+91'], ['NP', '+977'],
        ['AE', '+971'], ['AU', '+61'], ['NZ', '+64'], ['GB', '+44'], ['FR', '+33'], ['ES', '+34'], ['IT', '+39'],
        ['DE', '+49'], ['PL', '+48'], ['BG', '+359'], ['MX', '+52'], ['BR', '+55'], ['CA', '+1'], ['KZ', '+7'], ['RU', '+7']
    ];
    const DEFAULT_CC = { ko: '+82', ja: '+81', zh: '+86' };

    // 차량: 좌석 수(기사석 포함), 대형 캐리어 기준 적재 개수 (보수적으로 잡은 참고값). 서버 VEHICLE_TYPES 와 동일
    // auto: 자동 추천 대상. 프리미엄 차종은 고객이 직접 고를 때만
    const VEHICLES = [
        { key: 'sedan', seats: 4, bags: 2, auto: true },
        { key: 'van7', seats: 7, bags: 4, auto: true },
        { key: 'van9', seats: 9, bags: 6, auto: true },
        { key: 'mini15', seats: 15, bags: 10, auto: true },
        { key: 'prem20', seats: 20, bags: 15, auto: false },
        { key: 'mini25', seats: 25, bags: 12, auto: true },
        { key: 'limo28', seats: 28, bags: 20, auto: true },
        { key: 'bus45', seats: 45, bags: 45, auto: true }
    ];

    /**
     * 인원·짐 기준 추천 차량. 대형버스로도 부족하면 대형버스 여러 대.
     * 고객이 차종(prefKey)을 고르면 그 차종으로 필요한 대수만 계산.
     * bagUnits: 대형 캐리어 1 = 1, 골프백 1 = 1, 기내용 가방 3 = 1
     */
    function recommendVehicle(pax, bagUnits, prefKey) {
        if (!pax || pax < 1) return null;
        const bags = bagUnits || 0;
        const pref = VEHICLES.find(v => v.key === prefKey);
        if (pref) return { key: pref.key, count: Math.max(1, Math.ceil(pax / (pref.seats - 1)), Math.ceil(bags / pref.bags)), chosen: true };
        const auto = VEHICLES.filter(v => v.auto);
        // 표기 좌석에는 기사석이 포함되므로 승객은 좌석 수 - 1 까지 (서버 vehicle_for 와 동일)
        const single = auto.find(v => pax <= v.seats - 1 && bags <= v.bags);
        if (single) return { key: single.key, count: 1 };
        const big = VEHICLES[VEHICLES.length - 1];
        const count = Math.max(Math.ceil(pax / (big.seats - 1)), Math.ceil(bags / big.bags));
        // 조합 대안: 45인승 (n-1)대 + 남는 인원에 맞는 작은 차 1대 (서버 vehicle_for 와 동일)
        const restPax = pax - (big.seats - 1) * (count - 1);
        const restBags = Math.max(0, bags - big.bags * (count - 1));
        const small = auto.find(v => v.seats < big.seats && restPax <= v.seats - 1 && restBags <= v.bags);
        return { key: big.key, count, alt: small ? { key: small.key, big: count - 1 } : null };
    }

    // ---------- 자유 입력 체크리스트용 감지 규칙 (scratch 테스트: 43건 기준) ----------
    const MONTH = '(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)';
    const DETECTORS = {
        date: [
            new RegExp('\\b\\d{1,2}(?:st|nd|rd|th)?\\s+(?:of\\s+|de\\s+)?' + MONTH + '\\b', 'i'),
            new RegExp('\\b' + MONTH + '\\.?\\s+\\d{1,2}(?:st|nd|rd|th)?\\b', 'i'),
            /(?<![\d/])\d{1,2}\/\d{1,2}(?:\/\d{2,4})?(?![\d/])/,
            /\d{4}-\d{1,2}-\d{1,2}/,
            /\d{1,2}\s*월\s*\d{1,2}\s*일/,
            /\d{1,2}\s*月\s*\d{1,2}\s*日/
        ],
        pax: [
            /\d+\s*(?:-|–|to)?\s*(?:\d+\s*)?(?:pax|people|persons?|passengers?|guests|members|participants|students|travell?ers|adults|personas|명|人|位|名)/i,
            /(?:group of|group size|number of pax|passengers?|pax)\s*[:\-]?\s*\d+/i
        ],
        stay: [
            /hotel|hostel|resort|accommodation|lodg|airbnb|guest\s*house|\bstay|숙소|호텔|리조트|게스트하우스|ホテル|宿泊|酒店|住宿|民宿/i,
            /seoul|busan|jeju|incheon|suwon|gyeongju|daegu|jeonju|gangneung|sokcho|chuncheon|yeosu|pyeongchang|myeong-?dong|hongdae|gangnam|서울|부산|제주|인천|수원|경주|대구|전주|강릉|속초|춘천|여수|명동|홍대|강남|ソウル|釜山|済州|首尔|釜山|济州/i
        ],
        time: [
            /\b\d{1,2}:\d{2}\b/,
            /\b\d{1,2}\s?(?:am|pm)\b/i,
            /\d+\s*(?:hours?|hrs?|시간|時間|小时|小時)/i,
            /오전|오후|午前|午後|上午|下午|morning|evening|full[\s-]?day|half[\s-]?day/i
        ],
        luggage: [
            /luggage|suitcase|baggage|\bbags?\b|carrier|짐|캐리어|수하물|maleta|equipaje|行李|荷物|スーツケース/i
        ]
    };
    const CHECK_KEYS = ['date', 'pax', 'stay', 'time', 'luggage'];

    function detectItems(text) {
        const result = {};
        CHECK_KEYS.forEach(key => {
            result[key] = DETECTORS[key].some(re => re.test(text));
        });
        return result;
    }

    // 자유 입력에서 인원 추출 (추천 차량용). 여러 숫자가 있으면 가장 큰 값, "15-20명" 같은 범위는 큰 쪽.
    function extractPax(text) {
        const re = /(\d{1,4})(?:\s*(?:-|–|~|to)\s*(\d{1,4}))?\s*(?:pax|people|persons?|passengers?|guests|members|participants|students|travell?ers|adults|personas|명|人|位|名)/gi;
        const re2 = /(?:group of|group size|number of pax|passengers?|pax)\s*[:\-]?\s*(\d{1,4})/gi;
        const nums = [];
        let m;
        while ((m = re.exec(text))) nums.push(parseInt(m[2] || m[1], 10));
        while ((m = re2.exec(text))) nums.push(parseInt(m[1], 10));
        const valid = nums.filter(n => n >= 1 && n <= 2000);
        return valid.length ? Math.max(...valid) : null;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { recommendVehicle, detectItems, extractPax };
    }
    if (typeof document === 'undefined') return;

    // ---------- 화면 ----------
    const LANG = (document.documentElement.lang || 'en').slice(0, 2);
    const STR = I18N[LANG] || I18N.en;
    const t = (key, vars) => {
        let s = STR[key] !== undefined ? STR[key] : I18N.en[key];
        if (vars) Object.keys(vars).forEach(k => { s = s.replace('{' + k + '}', vars[k]); });
        return s;
    };
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const today = new Date(Date.now() + 9 * 3600000).toISOString().slice(0, 10); // 한국 날짜 기준

    const field = (name, label, attrs = '', type = 'text') =>
        `<div class="form-group"><label for="qf-${name}">${esc(t(label))}</label>` +
        `<input type="${type}" id="qf-${name}" name="${name}" ${attrs}></div>`;
    // 위치: 구글 장소 검색이 켜져 있으면 검색 목록, 아니면 지역 선택 + 주소 입력 (geo.php config 로 결정)
    const placeField = (name, prefix, label, ph, labelAttr = '') =>
        `<div class="form-group qf-place" data-place="${prefix}"><label for="qf-${name}" ${labelAttr}>${esc(t(label))}</label>` +
        `<div class="qf-place-row"><select name="${prefix}_zone" class="qf-zone" aria-label="${esc(t('zone_pick'))}" hidden></select>` +
        `<div class="qf-ac"><input type="text" id="qf-${name}" name="${name}" placeholder="${esc(ph)}" required maxlength="300" autocomplete="off">` +
        `<ul class="qf-ac-list" role="listbox" hidden></ul></div></div>` +
        `<input type="hidden" name="${prefix}_place_id"></div>`;
    const dateField = (name, label, req = true) =>
        `<div class="form-group qf-date"><label for="qf-${name}">${esc(t(label))}</label>` +
        `<input type="text" id="qf-${name}" class="qf-date-input" ${req ? 'required' : ''} autocomplete="off" inputmode="none" placeholder="${esc(t('date_ph'))}" aria-haspopup="dialog">` +
        `<input type="hidden" name="${name}" min="${today}"><div class="qf-cal" role="dialog" hidden></div></div>`;
    const timeField = (name, label, req = true) => field(name, label, req ? 'required' : '', 'time');
    const numField = (name, label, req = false) => field(name, label, `min="${req ? 1 : 0}" max="2000" inputmode="numeric" ${req ? 'required' : ''}`, 'number');
    const check = (name, label) =>
        `<label class="checkbox-label"><input type="checkbox" name="${name}" value="1"> ${esc(t(label))}</label>`;
    const select = (name, label, options, attrs = '') =>
        `<div class="form-group"><label for="qf-${name}">${esc(t(label))}</label><select id="qf-${name}" name="${name}" ${attrs}>` +
        options.map(([v, l]) => `<option value="${esc(v)}">${esc(l)}</option>`).join('') + '</select></div>';

    function renderForm() {
        const types = ['airport', 'transfer', 'day', 'multi'];
        const icons = { airport: '✈️', transfer: '📍', day: '🕐', multi: '📅' };
        const ccOptions = [['', t('cc_select')]].concat(COUNTRY_CODES.map(([c, code]) => [code, `${c} ${code}`]));
        return `
        <div class="qf-hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="qf-top">
            <p class="qf-step is-required">${esc(t('step_type'))}</p>
            <p class="qf-legend"><span class="qf-req-mark">*</span> ${esc(t('legend_req'))}</p>
        </div>
        <div class="qf-types" role="radiogroup">
            ${types.map(ty => `
            <label class="qf-type">
                <input type="radio" name="service_type" value="${ty}" required>
                <span class="qf-type-icon">${icons[ty]}</span>
                <span class="qf-type-title">${esc(t('type_' + ty))}</span>
                <span class="qf-type-desc">${esc(t('type_' + ty + '_desc'))}</span>
            </label>`).join('')}
        </div>
        <label class="qf-not-sure"><input type="radio" name="service_type" value="other"> ${esc(t('not_sure'))}</label>

        <div class="qf-body" hidden>
          <div class="qf-cols">
          <div class="qf-col">
            <div data-section="airport" hidden>
                <div class="form-row">
                    ${select('ap_direction', 'direction', [['pickup', t('dir_pickup')], ['dropoff', t('dir_dropoff')], ['both', t('dir_both')]])}
                    ${select('ap_airport', 'airport', ['icn1', 'icn2', 'gmp', 'pus', 'cju', 'port', 'other'].map(a => [a, t('ap_' + a)]))}
                </div>
                <div data-cond="ap_other" hidden>${field('ap_airport_other', 'ap_other_name', 'maxlength="100" placeholder="Daegu, Cheongju..."')}</div>
                <div class="form-row qf-row-3">
                    ${dateField('ap_date', 'date')}
                    <div class="form-group"><label for="qf-ap_time" data-label-time>${esc(t('arrival_time'))}</label><input type="time" id="qf-ap_time" name="ap_time" required></div>
                    ${field('ap_flight', 'flight', `placeholder="${esc(t('flight_ph'))}" maxlength="10" autocapitalize="characters"`)}
                </div>
                ${placeField('ap_place', 'ap', 'place_dest', t('place_ph'), 'data-label-place')}
                <div data-cond="ap_return" hidden>
                    <p class="qf-subhead">${esc(t('return_heading'))}</p>
                    <div class="form-row qf-row-3">
                        ${dateField('ap_return_date', 'date')}
                        ${timeField('ap_return_time', 'departure_time')}
                        ${field('ap_return_flight', 'flight', `placeholder="${esc(t('flight_ph'))}" maxlength="10"`)}
                    </div>
                </div>
                ${check('ap_split', 'split')}
                <div class="form-group" data-cond="ap_split" hidden><textarea name="ap_split_detail" rows="2" maxlength="1000" placeholder="${esc(t('split_ph'))}"></textarea></div>
            </div>

            <div data-section="transfer" hidden>
                ${placeField('tr_from', 'tr_from', 'from', t('from_ph'))}
                ${placeField('tr_to', 'tr_to', 'to', t('from_ph'))}
                <div class="form-row qf-row-pair">
                    ${dateField('tr_date', 'date')}
                    ${timeField('tr_time', 'time')}
                </div>
                ${[1, 2, 3].map(n => `<div class="form-group" data-stop="${n}" hidden><label for="qf-tr_stop${n}">${esc(t('stop'))} ${n}</label><input type="text" id="qf-tr_stop${n}" name="tr_stop${n}" maxlength="300" placeholder="${esc(t('from_ph'))}"></div>`).join('')}
                <button type="button" class="qf-link" data-add-stop>${esc(t('add_stop'))}</button>
                ${check('tr_roundtrip', 'roundtrip')}
                <div class="form-row qf-row-pair" data-cond="tr_roundtrip" hidden>
                    ${dateField('tr_return_date', 'return_date')}
                    ${timeField('tr_return_time', 'return_time')}
                </div>
                <div data-cond="tr_wait" hidden>${check('tr_wait', 'wait')}</div>
            </div>

            <div data-section="day" hidden>
                <div class="form-row qf-row-3">
                    ${dateField('dy_date', 'date')}
                    ${timeField('dy_time', 'start_time')}
                    ${select('dy_hours', 'hours', [4, 6, 8, 10].map(n => [String(n), t('hours_n', { n })]).concat([['12', t('hours_12')]]), 'required')}
                </div>
                ${placeField('dy_start', 'dy', 'start_place', t('place_ph'))}
                <div class="form-group"><label for="qf-dy_places">${esc(t('places'))}</label><textarea id="qf-dy_places" name="dy_places" rows="2" maxlength="1000" placeholder="${esc(t('places_ph'))}"></textarea></div>
            </div>

            <div data-section="multi" hidden>
                <div class="form-group qf-range" data-range>
                    <label for="qf-mt_range">${esc(t('mt_dates'))}</label>
                    <input type="text" id="qf-mt_range" class="qf-range-input" required autocomplete="off" inputmode="none" placeholder="${esc(t('range_ph'))}" aria-haspopup="dialog">
                    <input type="hidden" name="mt_start"><input type="hidden" name="mt_end">
                    <div class="qf-cal" role="dialog" aria-label="${esc(t('mt_dates'))}" hidden></div>
                </div>
                <div class="form-row">
                    ${numField('mt_pax', 'pax', true)}
                    ${select('mt_luggage', 'lug', [['', t('lug_pick')], ['none', t('lug_none')], ['one', t('lug_one')], ['many', t('lug_many')]])}
                </div>
            </div>
            <div data-section="multi other" hidden>
                <div class="form-group"><label for="qf-mt_itinerary" data-label-itinerary>${esc(t('itinerary'))}</label>
                    <textarea id="qf-mt_itinerary" name="mt_itinerary" rows="7" required maxlength="8000" placeholder="${esc(t('itinerary_ph'))}"></textarea>
                </div>
                <div class="qf-checklist">
                    <p>${esc(t('checklist'))}</p>
                    <ul>${CHECK_KEYS.map(k => `<li data-check="${k}">${esc(t('chk_' + k))}</li>`).join('')}</ul>
                </div>
            </div>

            <div class="form-group" data-section="airport transfer day" hidden>
                <label for="qf-notes">${esc(t('notes'))}</label>
                <textarea id="qf-notes" name="notes" rows="3" maxlength="2000" placeholder="${esc(t('notes_ph'))}"></textarea>
            </div>

          </div>
          <div class="qf-col qf-col-side">
            <div data-section="airport transfer day" hidden>
                <div class="form-row qf-row-pair">
                    ${numField('pax', 'pax', true)}
                    ${numField('bags_large', 'bags_large')}
                </div>
            </div>

            <div class="qf-vehicle" hidden>
                <span class="qf-vehicle-label"></span>
                <strong class="qf-vehicle-name"></strong>
                <label class="qf-vehicle-pick"><span>${esc(t('veh_pick'))}</span>
                    <select name="vehicle_pref">
                        <option value="">${esc(t('veh_auto'))}</option>
                        ${VEHICLES.map(v => `<option value="${v.key}">${esc(t('v_' + v.key))} · ${esc(t('veh_max', { n: v.seats - 1 }))}</option>`).join('')}
                    </select>
                </label>
                <small>${esc(t('vehicle_note'))}</small>
            </div>

            <div class="qf-price" hidden aria-live="polite">
                <span class="qf-price-label">${esc(t('std_price'))}</span>
                <strong class="qf-price-total"></strong>
                <span class="qf-price-usd"></span>
                <small class="qf-price-detail"></small>
            </div>

            <div class="qf-large" data-cond="large" hidden>
                <strong data-optional="${esc(t('optional'))}">${esc(t('large_title'))}</strong>
                <p>${esc(t('large_desc'))}</p>
                <textarea name="large_note" rows="2" maxlength="1000" placeholder="${esc(t('large_ph'))}"></textarea>
            </div>

            <p class="qf-subhead">${esc(t('contact'))}</p>
            <div class="form-row">
                ${field('name', 'name', 'required maxlength="100" autocomplete="name"')}
                ${field('email', 'email', 'required maxlength="200" autocomplete="email" pattern="[^@\\s]+@[^@\\s]+\\.[^@\\s]+"', 'email')}
            </div>
            <div class="form-group"><label for="qf-phone">${esc(t('phone'))}</label>
                <div class="qf-phone">
                    <select name="phone_cc" aria-label="${esc(t('cc_select'))}" required>${ccOptions.map(([v, l]) => `<option value="${esc(v)}">${esc(l)}</option>`).join('')}</select>
                    <input type="tel" id="qf-phone" name="phone" required maxlength="30" autocomplete="tel-national">
                </div>
            </div>

            <!-- 선택 항목은 접어둠 (대부분의 고객은 열지 않고 제출) -->
            <details class="qf-more">
                <summary>${esc(t('more_info'))}</summary>
                <div data-section="airport transfer day" hidden>
                    <div class="form-row qf-row-pair">
                        ${numField('bags_carry', 'bags_carry')}
                        ${numField('golf', 'golf')}
                    </div>
                    <div class="qf-checks"><span class="qf-checks-label">${esc(t('special'))}</span>
                        ${check('sp_sports', 'sp_sports')}${check('sp_ski', 'sp_ski')}${check('sp_stroller', 'sp_stroller')}
                    </div>
                </div>
                ${field('org_name', 'org_name', 'maxlength="150" autocomplete="organization"')}
            </details>

            <div class="qf-policy" hidden></div>
            <button type="submit" class="btn btn-primary btn-large">${esc(t('submit'))}</button>
          </div>
          </div>
        </div>`;
    }

    /**
     * 필수/선택 표시: required 입력칸의 라벨에 *, 그 밖의 입력칸 라벨에 "선택" 배지.
     * 라벨 문구가 바뀌어도(방향 전환 등) 유지되도록 클래스·data 속성으로 표시합니다.
     */
    // ---------- 달력 (날짜 하나 · 기간) : 브라우저 기본 달력 대신 크고 보기 좋은 달력 ----------
    const LOCALE = { ko: 'ko-KR', ja: 'ja-JP', zh: 'zh-CN' }[LANG] || 'en-US';
    const CAL_FMT = {
        month: new Intl.DateTimeFormat(LOCALE, { year: 'numeric', month: 'long', timeZone: 'UTC' }),
        day: new Intl.DateTimeFormat(LOCALE, { month: 'numeric', day: 'numeric', weekday: 'short', timeZone: 'UTC' }),
        full: new Intl.DateTimeFormat(LOCALE, { year: 'numeric', month: 'long', day: 'numeric', weekday: 'short', timeZone: 'UTC' }),
        week: new Intl.DateTimeFormat(LOCALE, { weekday: 'short', timeZone: 'UTC' })
    };
    const toDate = str => new Date(str + 'T00:00:00Z');
    const toStr = d => d.toISOString().slice(0, 10);
    const monthOf = str => toDate(str.slice(0, 8) + '01');
    const addMonths = (d, n) => new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1));
    let HOLIDAYS = {}; // 한국 공휴일 {YYYY-MM-DD: 이름} — geo.php config 에서 채움

    /** 숨은 날짜 칸(YYYY-MM-DD) 값을 보이는 칸에 짧게 "10. 28. (수)" 로 표시 (전체 날짜는 칸에 마우스를 올리면) */
    function showDate(hidden) {
        const box = hidden.closest('.qf-date');
        if (!box) return;
        const input = box.querySelector('.qf-date-input');
        input.value = hidden.value ? CAL_FMT.day.format(toDate(hidden.value)) : '';
        input.title = hidden.value ? CAL_FMT.full.format(toDate(hidden.value)) : '';
    }

    /** 한 달 그리기. sel = { start, end, min } (날짜 하나면 start 만) */
    function calMonth(first, sel) {
        const y = first.getUTCFullYear(), m = first.getUTCMonth();
        const count = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
        const band = sel.start && sel.end && sel.end > sel.start;
        const week = [0, 1, 2, 3, 4, 5, 6].map(i => `<span class="${i === 0 ? 'is-sun' : i === 6 ? 'is-sat' : ''}">${esc(CAL_FMT.week.format(new Date(Date.UTC(2023, 0, 1 + i))))}</span>`).join('');
        let cells = '<span></span>'.repeat(first.getUTCDay());
        for (let d = 1; d <= count; d++) {
            const day = new Date(Date.UTC(y, m, d));
            const str = toStr(day);
            const dow = day.getUTCDay();
            const holiday = HOLIDAYS[str];
            const cls = [
                str === sel.start ? 'is-start' : '', str === sel.end ? 'is-end' : '',
                band && str > sel.start && str < sel.end ? 'is-between' : '',
                band && (str === sel.start || str === sel.end) ? 'has-band' : '',
                str === today ? 'is-today' : '', holiday || dow === 0 ? 'is-sun' : dow === 6 ? 'is-sat' : ''
            ].filter(Boolean).join(' ');
            cells += `<button type="button" class="${cls}" data-date="${str}" ${str < sel.min ? 'disabled' : ''}${holiday ? ` title="${esc(holiday)}"` : ''}><span>${d}</span></button>`;
        }
        return `<div class="qf-cal-month"><p class="qf-cal-title">${esc(CAL_FMT.month.format(first))}</p><div class="qf-cal-grid qf-cal-week">${week}</div><div class="qf-cal-grid">${cells}</div></div>`;
    }

    /**
     * 달력 팝업 공통: 열기·닫기·달 넘기기·바깥 클릭. opts:
     *   mode 'single' | 'range', sel() → {start, end, min}, pick(date) → 닫을지(true),
     *   hint() 위쪽 안내 문구, footer() 아래 영역 HTML(기간만), onFooter(el)
     */
    function calendar(box, opts) {
        const input = box.querySelector('input[type="text"]');
        const cal = box.querySelector('.qf-cal');
        let view = null;
        let hover = '';
        const months = () => (opts.mode === 'range' && window.matchMedia('(min-width: 640px)').matches ? 2 : 1);

        function draw() {
            const sel = opts.sel();
            const shown = Object.assign({}, sel);
            if (opts.mode === 'range' && sel.start && !sel.end && hover > sel.start) shown.end = hover;
            const list = [];
            for (let i = 0; i < months(); i++) list.push(addMonths(view, i));
            const atFirst = view <= monthOf(sel.min);
            const holidays = [];
            list.forEach(first => {
                Object.keys(HOLIDAYS).forEach(d => { if (d.slice(0, 7) === toStr(first).slice(0, 7)) holidays.push(d); });
            });
            cal.classList.toggle('qf-cal-range', opts.mode === 'range');
            cal.innerHTML = `
                <div class="qf-cal-nav">
                    <button type="button" data-nav="-1" aria-label="${esc(t('prev_month'))}" ${atFirst ? 'disabled' : ''}>‹</button>
                    <span>${esc(opts.hint ? opts.hint() : '')}</span>
                    <button type="button" data-nav="1" aria-label="${esc(t('next_month'))}">›</button>
                </div>
                <div class="qf-cal-months">${list.map(first => calMonth(first, shown)).join('')}</div>
                ${holidays.length ? `<p class="qf-cal-holidays">${holidays.sort().map(d => `<span><b>${Number(d.slice(5, 7))}/${Number(d.slice(8))}</b> ${esc(HOLIDAYS[d])}</span>`).join('')}</p>` : ''}
                ${opts.footer ? opts.footer() : ''}`;
        }

        function place() {
            // 칸 왼쪽에 맞춰 열되, 화면 밖으로 넘치면 안쪽으로 밀어 넣음 (좁은 화면에서도 전부 보이게)
            const gap = 8;
            cal.style.left = '0px';
            const boxLeft = box.getBoundingClientRect().left;
            const r = cal.getBoundingClientRect();
            let left = 0;
            if (r.right > window.innerWidth - gap) left -= r.right - (window.innerWidth - gap);
            if (boxLeft + left < gap) left = gap - boxLeft;
            cal.style.left = left + 'px';
        }

        function open() {
            if (!cal.hidden) return;
            const sel = opts.sel();
            view = monthOf(sel.start && sel.start >= sel.min ? sel.start : sel.min);
            cal.hidden = false;
            box.classList.add('is-open');
            draw();
            place();
        }

        function close() {
            cal.hidden = true;
            box.classList.remove('is-open');
            hover = '';
        }

        input.addEventListener('click', open);
        input.addEventListener('focus', open);
        input.addEventListener('keydown', e => {
            if (e.key === 'Escape') close();
            else if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') { e.preventDefault(); open(); }
            else if (e.key !== 'Tab') e.preventDefault(); // 직접 입력 대신 달력으로만
        });
        cal.addEventListener('click', e => {
            const btn = e.target.closest('button');
            if (!btn || btn.disabled) return;
            if (btn.dataset.nav) {
                view = addMonths(view, Number(btn.dataset.nav));
            } else if (btn.dataset.date) {
                if (opts.pick(btn.dataset.date)) { close(); return; }
            } else if (opts.onFooter && opts.onFooter(btn)) {
                close();
                return;
            }
            draw();
        });
        if (opts.mode === 'range') {
            cal.addEventListener('mouseover', e => {
                const btn = e.target.closest('[data-date]');
                const sel = opts.sel();
                if (!btn || !sel.start || sel.end || btn.dataset.date === hover) return;
                hover = btn.dataset.date;
                draw();
            });
        }
        document.addEventListener('click', e => { if (!box.contains(e.target)) close(); });
        return { close, redraw: () => { if (!cal.hidden) draw(); } };
    }

    /** 날짜 하나 고르는 칸 (공항·1회 이동·하루 대절 날짜, 복귀일). 최소 날짜는 숨은 칸의 min (복귀일은 출발일) */
    function setupDates(form, onChange) {
        form.querySelectorAll('.qf-date').forEach(box => {
            const hidden = box.querySelector('input[type="hidden"]');
            calendar(box, {
                mode: 'single',
                sel: () => ({ start: hidden.value, min: hidden.min || today }),
                hint: () => box.querySelector('label').textContent.replace(/\s*\*$/, '').replace(/선택$|任意$|optional$/i, '').trim(),
                pick: date => {
                    hidden.value = date;
                    showDate(hidden);
                    box.querySelector('.qf-date-input').classList.remove('op-invalid');
                    onChange();
                    return true;
                }
            });
        });
    }

    /**
     * 기간 달력: 달력 하나에서 시작일 → 종료일 순서로 고름 (여행 사이트 방식).
     * 값은 숨은 칸 mt_start / mt_end 에 YYYY-MM-DD 로 들어가고, 보이는 칸은 요약만 보여줌.
     */
    function setupRange(form, onChange) {
        const box = form.querySelector('[data-range]');
        if (!box) return;
        const input = box.querySelector('.qf-range-input');
        const startEl = form.elements.mt_start, endEl = form.elements.mt_end;
        const days = (a, b) => Math.round((toDate(b) - toDate(a)) / 86400000);

        function summary() {
            const a = startEl.value, b = endEl.value;
            if (!a) return '';
            if (!b) return `${CAL_FMT.day.format(toDate(a))} → ${t('range_end')}`;
            const n = days(a, b);
            return `${CAL_FMT.day.format(toDate(a))} → ${CAL_FMT.day.format(toDate(b))} · ${n ? t('range_nights', { n, d: n + 1 }) : t('range_day')}`;
        }

        function sync() {
            input.value = summary();
            input.classList.remove('op-invalid');
            onChange();
        }

        calendar(box, {
            mode: 'range',
            sel: () => ({ start: startEl.value, end: endEl.value, min: today }),
            hint: () => t(startEl.value && !endEl.value ? 'range_hint_end' : 'range_hint_start'),
            pick: d => {
                if (!startEl.value || endEl.value || d < startEl.value) {
                    startEl.value = d;
                    endEl.value = '';
                } else {
                    endEl.value = d; // 같은 날을 다시 누르면 당일
                }
                sync();
                return !!endEl.value;
            },
            footer: () => `<div class="qf-cal-foot"><span>${esc(summary())}</span>
                <button type="button" class="qf-link" data-clear>${esc(t('range_clear'))}</button>
                <button type="button" class="btn btn-primary" data-done>${esc(t('range_done'))}</button></div>`,
            onFooter: btn => {
                if ('clear' in btn.dataset) {
                    startEl.value = endEl.value = '';
                    sync();
                    return false;
                }
                return 'done' in btn.dataset;
            }
        });
    }

    function markRequired(form, optionalText) {
        form.querySelectorAll('.form-group').forEach(group => {
            const label = group.querySelector('label');
            const control = group.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea');
            if (!label || !control) return;
            if (group.querySelector('[required]')) {
                label.classList.add('is-required');
            } else if (control.tagName !== 'SELECT') {
                label.dataset.optional = optionalText;
            }
        });
    }

    function init() {
        const form = document.getElementById('quoteForm');
        if (!form) return;
        const startedAt = Date.now();
        form.innerHTML = renderForm();
        markRequired(form, t('optional'));
        form.noValidate = false;
        form.classList.add('qf');

        const $ = sel => form.querySelector(sel);
        const body = $('.qf-body');
        const cc = form.elements.phone_cc;
        if (DEFAULT_CC[LANG]) cc.value = DEFAULT_CC[LANG];

        const show = (el, on) => { if (el) el.hidden = !on; };
        const val = name => (form.elements[name] && !form.elements[name].disabled) ? form.elements[name].value : '';
        const num = name => parseInt(val(name), 10) || 0;
        const checked = name => !!(form.elements[name] && form.elements[name].checked);

        // 숨겨진 영역의 입력은 비활성화 → 검증·전송에서 빠짐
        function syncDisabled() {
            form.querySelectorAll('input, select, textarea').forEach(c => {
                if (c.name === 'website') return;
                c.disabled = !!c.closest('[hidden]');
            });
        }

        function currentType() {
            const r = form.querySelector('input[name="service_type"]:checked');
            return r ? r.value : '';
        }

        let lastVehicle = null;
        let wasLarge = false;
        let stopsShown = 0;
        function refresh() {
            const type = currentType();
            show(body, !!type);
            form.querySelectorAll('.qf-type').forEach(l => l.classList.toggle('active', l.querySelector('input').checked));
            $('.qf-not-sure').classList.toggle('active', type === 'other');
            form.querySelectorAll('[data-section]').forEach(s => show(s, s.dataset.section.split(' ').includes(type)));

            const dir = form.elements.ap_direction.value;
            show($('[data-cond="ap_return"]'), dir === 'both');
            $('[data-label-time]').textContent = t(dir === 'dropoff' ? 'departure_time' : 'arrival_time');
            $('[data-label-place]').textContent = t(dir === 'dropoff' ? 'place_pickup' : 'place_dest');
            show($('[data-cond="ap_split"]'), checked('ap_split'));
            show($('[data-cond="tr_roundtrip"]'), checked('tr_roundtrip'));
            show($('[data-cond="ap_other"]'), form.elements.ap_airport.value === 'other');
            // 복귀·종료일은 출발·시작일 이후만 고를 수 있게
            [['ap_date', 'ap_return_date'], ['tr_date', 'tr_return_date'], ['mt_start', 'mt_end']].forEach(([from, to]) => {
                const a = form.elements[from], b = form.elements[to];
                if (a && b) {
                    b.min = a.value || today;
                    if (b.value && b.value < b.min) {
                        b.value = '';
                        showDate(b);
                    }
                }
            });
            form.querySelectorAll('.op-invalid').forEach(el => { if (el.value) el.classList.remove('op-invalid'); });
            // 같은 날 왕복일 때만 현장 대기 여부를 물음
            show($('[data-cond="tr_wait"]'), checked('tr_roundtrip') && (!form.elements.tr_return_date.value || form.elements.tr_return_date.value === form.elements.tr_date.value));
            form.querySelectorAll('[data-stop]').forEach(el => show(el, Number(el.dataset.stop) <= stopsShown));
            show($('[data-add-stop]'), stopsShown < 3);
            $('[data-label-itinerary]').textContent = t(type === 'other' ? 'other_label' : 'itinerary');
            form.elements.mt_itinerary.placeholder = t(type === 'other' ? 'other_ph' : 'itinerary_ph');
            syncDisabled();

            // 체크리스트 (여러 날 대절·기타)
            if (type === 'multi' || type === 'other') {
                const found = detectItems(val('mt_itinerary'));
                // 칸으로 받은 값이 있으면 체크된 것으로
                found.date = found.date || !!val('mt_start');
                found.pax = found.pax || !!val('mt_pax');
                found.luggage = found.luggage || !!val('mt_luggage');
                form.querySelectorAll('[data-check]').forEach(li => li.classList.toggle('done', found[li.dataset.check]));
            }

            // 추천 차량
            let pax, bagUnits;
            let assumed = false;
            if (type === 'multi' || type === 'other') {
                const text = val('mt_itinerary');
                pax = num('mt_pax') || extractPax(text);
                const lug = val('mt_luggage');
                if (lug) {
                    bagUnits = { none: 0, one: pax, many: Math.ceil(pax * 1.5) }[lug];
                } else {
                    assumed = /luggage|suitcase|baggage|airport|\bicn\b|캐리어|짐|공항|行李|荷物|机场|空港/i.test(text);
                    bagUnits = assumed ? pax : 0;
                }
                if (/golf|골프|ゴルフ|高尔夫/i.test(text)) bagUnits += pax;
            } else {
                pax = num('pax');
                const hasBags = val('bags_large') !== '' || val('bags_carry') !== '' || val('golf') !== '';
                bagUnits = num('bags_large') + num('golf') + Math.ceil(num('bags_carry') / 3);
                // 공항 이동인데 짐을 안 적으면 1인 1개로 가정 (서버와 동일)
                if (!hasBags && type === 'airport') {
                    bagUnits = pax;
                    assumed = true;
                }
            }
            const autoPick = recommendVehicle(pax, bagUnits);
            const pref = val('vehicle_pref');
            lastVehicle = pref ? recommendVehicle(pax, bagUnits, pref) : autoPick;
            show($('.qf-vehicle'), !!type);
            $('.qf-vehicle-label').textContent = t(pref ? 'vehicle_chosen' : 'vehicle');
            if (lastVehicle) {
                const v = lastVehicle;
                const alt = v.alt ? ' · ' + t('or_alt', { a: `${t('v_' + v.key)} × ${v.alt.big} + ${t('v_' + v.alt.key)}` }) : '';
                $('.qf-vehicle-name').textContent = t('v_' + v.key) + (v.count > 1 ? ` × ${v.count}` : '') + alt
                    + (v.count > 1 && v.key === 'bus45' ? ` (${t('seats_note')})` : '') + (assumed ? ` (${t('lug_assumed')})` : '');
            } else {
                $('.qf-vehicle-name').textContent = pref ? t('v_' + pref) : t('veh_need_pax');
            }
            // 대형 단체 안내는 고객 선택과 무관하게 자동 추천 기준 (대형버스 3대 이상)
            const large = !!(autoPick && autoPick.count >= 3);
            show($('[data-cond="large"]'), large);
            if (large !== wasLarge) {
                wasLarge = large;
                syncDisabled();
            }
            schedulePrice();
        }

        // ---------- 표준가: 공항·1회 이동·하루 대절은 서버(geo.php)가 계산한 가격을 바로 보여주고 예약·결제로 ----------
        let geo = { places: false, zones: [], payment: false };
        let instant = null; // 마지막으로 받은 표준가 (없으면 견적 요청)
        let priceTimer = null;
        let priceSeq = 0;
        const submitBtn = form.querySelector('button[type="submit"]');

        function submitLabel() {
            if (!instant) return t('submit');
            return t(geo.payment ? 'book_pay' : 'book_req', { x: instant.total_text });
        }

        function schedulePrice() {
            clearTimeout(priceTimer);
            priceTimer = setTimeout(fetchPrice, 250);
        }

        async function fetchPrice() {
            const type = currentType();
            const box = $('.qf-price');
            const seq = ++priceSeq;
            if (!['airport', 'transfer', 'day'].includes(type)) {
                instant = null;
                show(box, false);
            } else {
                try {
                    const res = await fetch('geo.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'price', lang: LANG, service_type: type, fields: Object.fromEntries(new FormData(form)), estimate: true })
                    });
                    const r = await res.json();
                    if (seq !== priceSeq) return; // 그 사이 입력이 바뀜
                    // 정확한 요금일 때만 예약·결제 버튼으로 (빈 칸을 기본값으로 채운 예상가는 안내만)
                    instant = r.total && !r.estimate ? r : null;
                    show(box, true);
                    box.classList.toggle('is-hint', !r.total);
                    box.classList.toggle('is-estimate', !!r.estimate);
                    $('.qf-price-label').textContent = t(r.total && !r.estimate ? 'std_price' : r.estimate ? 'est_price' : 'std_price');
                    $('.qf-price-usd').textContent = r.total && r.usd ? t('usd_line', { x: r.usd + (r.estimate ? '~' : '') }) : '';
                    if (r.need_route) {
                        // 1회 이동: 출발지·도착지를 고르는 즉시 금액이 나옴 (그 전엔 요금식 대신 안내만)
                        $('.qf-price-total').textContent = '';
                        $('.qf-price-detail').textContent = t('from_note');
                    } else if (r.estimate) {
                        $('.qf-price-total').textContent = r.total_text + '~';
                        $('.qf-price-detail').textContent = [r.vehicle, t('est_note', { a: r.assumed.map(x => t('as_' + x)).join('·') })].join(' · ');
                    } else if (r.total) {
                        // 편도마다 거리와 할증 (예: 63km · 주말 +10%)
                        const legs = (r.legs || []).map(l => [l.km !== null ? t('km', { n: l.km }) : '']
                            .concat((l.parts || []).map(x => t('sur', { p: x.percent, l: t('sur_' + x.key) }))).filter(Boolean).join(' · ')).filter(Boolean);
                        $('.qf-price-total').textContent = r.total_text;
                        $('.qf-price-detail').textContent = [r.vehicle, legs.join(' / '), t('price_note')].filter(Boolean).join(' · ');
                    } else {
                        $('.qf-price-total').textContent = '';
                        $('.qf-price-detail').textContent = t('r_' + r.reason) || t('r_price');
                    }
                } catch (err) {
                    instant = null;
                    show(box, false);
                }
            }
            if (!submitBtn.disabled) submitBtn.textContent = submitLabel();
        }

        // 주소 검색 목록 (구글 장소). 고르면 장소 ID 를 숨은 칸에 넣고, 다시 타이핑하면 지움
        function setupPlace(group) {
            const input = group.querySelector('input[type="text"]');
            const list = group.querySelector('.qf-ac-list');
            const idField = group.querySelector('input[type="hidden"]');
            let items = [];
            let active = -1;
            let timer = null;
            let session = newSession();
            function newSession() {
                return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2);
            }
            function close() {
                list.hidden = true;
                active = -1;
            }
            function draw() {
                list.innerHTML = items.map((it, i) => `<li role="option" data-i="${i}" class="${i === active ? 'is-active' : ''}"><strong>${esc(it.main)}</strong>${it.sub ? `<span>${esc(it.sub)}</span>` : ''}</li>`).join('');
                list.hidden = !items.length;
            }
            function pick(i) {
                const it = items[i];
                if (!it) return;
                input.value = it.main + (it.sub ? ', ' + it.sub : '');
                idField.value = it.id;
                session = newSession();
                close();
                refresh();
            }
            input.addEventListener('input', () => {
                idField.value = '';
                clearTimeout(timer);
                const q = input.value.trim();
                if (q.length < 2) { items = []; draw(); return; }
                timer = setTimeout(async () => {
                    try {
                        const res = await fetch(`geo.php?action=autocomplete&lang=${LANG}&session=${encodeURIComponent(session)}&q=${encodeURIComponent(q)}`);
                        const r = await res.json();
                        if (input.value.trim() !== q) return;
                        items = r.items || [];
                        active = -1;
                        draw();
                    } catch (err) { /* 검색이 안 돼도 주소는 그대로 입력 가능 */ }
                }, 250);
            });
            input.addEventListener('keydown', e => {
                if (list.hidden) return;
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                    draw();
                } else if (e.key === 'Enter' && active >= 0) {
                    e.preventDefault();
                    pick(active);
                } else if (e.key === 'Escape') {
                    close();
                }
            });
            list.addEventListener('mousedown', e => {
                const li = e.target.closest('[data-i]');
                if (li) { e.preventDefault(); pick(Number(li.dataset.i)); }
            });
            input.addEventListener('blur', () => setTimeout(close, 150));
        }

        // 주소 검색을 쓸 수 없으면 지역 선택을 보여줌 (표준가 계산용)
        async function loadGeo() {
            try {
                const res = await fetch(`geo.php?action=config&lang=${LANG}`);
                geo = Object.assign(geo, await res.json());
                HOLIDAYS = geo.holidays || {};
            } catch (err) { /* 표준가 없이 견적 요청으로 동작 */ }
            form.querySelectorAll('.qf-place').forEach(group => {
                const zone = group.querySelector('.qf-zone');
                if (geo.places) {
                    setupPlace(group);
                } else if (geo.zones.length) {
                    zone.innerHTML = `<option value="">${esc(t('zone_pick'))}</option>` + geo.zones.map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join('')
                        + `<option value="other">${esc(t('zone_other'))}</option>`;
                    zone.required = true;
                    zone.hidden = false;
                    group.classList.add('has-zone');
                }
            });
            markRequired(form, t('optional'));
            syncDisabled();
            refresh();
        }
        loadGeo();

        setupDates(form, refresh);
        setupRange(form, refresh);
        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        $('[data-add-stop]').addEventListener('click', () => {
            stopsShown = Math.min(3, stopsShown + 1);
            refresh();
            const input = form.elements['tr_stop' + stopsShown];
            if (input) input.focus();
        });
        refresh();
        renderPolicy($('.qf-policy'));

        form.addEventListener('submit', async e => {
            e.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const data = Object.fromEntries(new FormData(form));
            const type = currentType();
            const payload = {
                lang: LANG,
                service_type: type,
                fields: data,
                checklist: (type === 'multi' || type === 'other') ? detectItems(data.mt_itinerary || '') : null,
                vehicle: lastVehicle,
                page: window.location.pathname,
                elapsed_ms: Date.now() - startedAt
            };
            button.disabled = true;
            button.textContent = t('sending');
            try {
                const res = await fetch('quote-submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await res.json().catch(() => ({}));
                if (res.ok && result.success && result.instant && result.link) {
                    // 표준가 예약: 견적 페이지로 가서 바로 결제창을 엶 (결제를 닫아도 그 페이지에서 다시 결제 가능)
                    window.location.href = result.link + (geo.payment ? '&autopay=1' : '') + '#pay';
                    return;
                } else if (res.ok && result.success) {
                    showSuccess(form, result, data.email);
                } else if (res.status === 422 && result.fields) {
                    markInvalid(form, result.fields);
                } else {
                    alertError(res.status === 429 ? t('err_rate') : t('err'));
                }
            } catch (err) {
                console.error('Quote submit error:', err);
                alertError(t('err'));
            } finally {
                button.disabled = false;
                button.textContent = submitLabel();
            }
        });
    }

    // quote-policy.json 의 포함·불포함 항목을 제출 버튼 위에 한 줄로 표시 (없으면 숨김)
    async function renderPolicy(box) {
        try {
            const res = await fetch('quote-policy.json', { cache: 'no-cache' });
            if (!res.ok) return;
            const policy = await res.json();
            const label = key => t('c_' + key) || key;
            const parts = [];
            if ((policy.included || []).length) parts.push(`<span class="qf-policy-inc">✓ ${esc(t('policy_inc'))}: ${policy.included.map(k => esc(label(k))).join(', ')}</span>`);
            if ((policy.extra || []).length) parts.push(`<span class="qf-policy-ext">${esc(t('policy_ext'))}: ${policy.extra.map(k => esc(label(k))).join(', ')}</span>`);
            if (!parts.length) return;
            box.innerHTML = parts.join('');
            box.hidden = false;
        } catch (err) {
            // 정책 파일이 없어도 폼은 그대로 동작
        }
    }

    function alertError(message) {
        if (typeof window.showNotification === 'function') {
            window.showNotification('❌ ' + message, 'error');
        } else {
            window.alert(message);
        }
    }

    /** 서버가 거부한 칸에 빨간 표시 + 칸 이름 안내 */
    function markInvalid(form, fields) {
        form.querySelectorAll('.op-invalid').forEach(el => el.classList.remove('op-invalid'));
        const names = [];
        fields.forEach(name => {
            const target = name === 'pax' ? (form.querySelector('[name="pax"]:not([disabled])') || form.querySelector('[name="mt_pax"]:not([disabled])'))
                : (name === 'mt_start' || name === 'mt_end') ? form.querySelector('#qf-mt_range')
                    : form.querySelector(`#qf-${name}:not([disabled])`) || form.querySelector(`[name="${name}"]:not([disabled])`);
            if (!target) return;
            target.classList.add('op-invalid');
            const fold = target.closest('details');
            if (fold) fold.open = true;
            const label = form.querySelector(`label[for="${target.id}"]`);
            names.push(label ? label.textContent.replace(/\s*\*$/, '') : name);
        });
        alertError(t('err_fields', { f: names.join(', ') || fields.join(', ') }));
        const first = form.querySelector('.op-invalid');
        if (first) {
            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            first.focus();
        }
    }

    function showSuccess(form, result, email) {
        form.innerHTML = `
        <div class="qf-success">
            <div class="qf-success-icon">✅</div>
            <h3>${esc(t('ok_title'))}</h3>
            <p class="qf-ref">${esc(t('ok_ref'))}: <strong>${esc(result.ref || '')}</strong></p>
            <p>${esc(t(result.email_sent ? 'ok_mail' : 'ok_nomail'))}</p>
            ${email ? `<p class="qv-small">${esc(t('sent_to', { email }))}</p>` : ''}
            ${result.link ? `<a class="btn btn-primary" href="${esc(result.link)}">${esc(t('ok_view'))}</a>` : ''}
            <button type="button" class="qf-link qf-again" data-again>${esc(t('ok_again'))}</button>
        </div>`;
        form.querySelector('[data-again]').addEventListener('click', () => window.location.reload());
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
