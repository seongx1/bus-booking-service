<?php
/**
 * Plugin Name: WTE 한글 라벨 (WP Travel Engine)
 * Description: WP Travel Engine 플러그인의 트립 상세 라벨(Transportation, Accommodation 등)을 한글로 일괄 치환합니다. Loco에서 하나씩 번역할 필요 없음.
 * Version: 1.0
 * Author: 너구리여행사
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'gettext', 'wte_korean_labels_replace', 20, 3 );

/**
 * WP Travel Engine 도메인 문자열만 한글로 치환
 */
function wte_korean_labels_replace( $translated, $text, $domain ) {
	if ( $domain !== 'wp-travel-engine' && $domain !== 'wptravelengine-elementor-widgets' ) {
		return $translated;
	}

	$labels = array(
		// 트립 상세 라벨
		'Transportation'    => '교통편',
		'Accommodation'     => '숙박',
		'Accomodation'      => '숙박', // 오타 변형
		'Maximum Altitude'  => '최고 고도',
		'Departure from'    => '출발지',
		'Best season'       => '권장 시즌',
		'Tour type'         => '여행 유형',
		'Meals'             => '식사',
		'Language'          => '언어',
		'Fitness level'     => '난이도',
		'Group Size'        => '그룹 인원',
		'Minimum Age'       => '최소 연령',
		'Maximum Age'       => '최대 연령',
		// 버튼·기타
		'Check Availability' => '예약 가능 여부 확인',
		'Need help with booking? Send Us A Message' => '예약이 필요하신가요? 문의하기',
		'Best Price Guaranteed' => '최저가 보장',
		'No Booking Fees'  => '예약 수수료 없음',
		'Professional Local Guide' => '현지 전문 가이드',
		'Overview'          => '개요',
		'Itinerary'         => '일정',
		'Cost'              => '비용',
		'FAQs'              => '자주 묻는 질문',
		'Map'               => '지도',
		'Gallery'            => '갤러리',
		'Video'             => '동영상',
		'Trips'             => '여행 상품',
		'Home'              => '홈',
		'Destination'       => '목적지',
	);

	if ( isset( $labels[ $text ] ) ) {
		return $labels[ $text ];
	}

	return $translated;
}
