# WordPress + WP Travel Engine — 테마/플러그인 영어 라벨 한글화 구조

트립 상세 페이지(예: Everest Base Camp Trek)에서 **직접 수정 가능한 값**과 **테마/플러그인에 박힌 영어 라벨**을 구분하고, 라벨 한글화 방법을 정리한 문서입니다.

---

## 1. 페이지 구조 (라벨 vs 값)

트립 상세 페이지는 **라벨(고정)** + **값(편집 가능)** 쌍으로 되어 있습니다.

| 구분 | 예시 (영어 라벨) | 예시 (값 — 직접 편집 가능) | 비고 |
|------|------------------|---------------------------|------|
| **라벨** | Transportation | Bus, Airlines | 플러그인/테마 고정 문자열 → 한글화 대상 |
| **라벨** | Accommodation | 3 Stars Hotels | 위와 동일 |
| **라벨** | Maximum Altitude | 5,416 metres | 위와 동일 |
| **라벨** | Departure from | Kathmandu | 위와 동일 |
| **라벨** | Best season | Feb, Mar, Apr & May | 위와 동일 |
| **라벨** | Tour type | Eco-Tour, Hiking | 위와 동일 |
| **라벨** | Meals | All meals during the trek | 위와 동일 |
| **라벨** | Language | English, Spanish, … | 위와 동일 |
| **라벨** | Fitness level | Easy to Moderate | 위와 동일 |
| **라벨** | Group Size | 2-15 | 위와 동일 |
| **라벨** | Minimum Age | 12 | 위와 동일 |
| **라벨** | Maximum Age | 65 | 위와 동일 |

**값**은 WordPress 관리자 → 각 트립 편집 화면에서 수정 가능합니다.  
**라벨**은 코드/번역 파일에 들어 있으므로 아래 두 가지 방법으로 한글로 바꿀 수 있습니다.

---

## 2. 라벨이 나오는 위치 (구조)

- **WP Travel Engine 플러그인**  
  트립 상세의 “Transportation”, “Accommodation”, “Maximum Altitude”, “Departure from”, “Best season”, “Tour type”, “Meals”, “Language”, “Fitness level”, “Group Size”, “Minimum Age”, “Maximum Age” 등은 플러그인 템플릿/문자열에서 출력됩니다.
- **사용 중인 테마**  
  레이아웃, 탭 이름(Overview, Itinerary, Cost, FAQs, Map), 버튼 문구(Check Availability, Gallery, Video 등) 중 일부는 테마 쪽 문자열일 수 있습니다.
- **Loco Translate**  
  관리자 메뉴에 이미 있음. 플러그인·테마가 `__()`, `_e()` 등 번역 함수를 쓰면 여기서 한글 번역을 넣을 수 있습니다.
- **Labels 기능**  
  WP Travel Engine 전용. **Settings → Display → Labels**에서 “Initial Text → Modified Text”로 일부 정적 문자열을 교체할 수 있습니다. (예: Check Availability → 예약 가능 여부 확인)

---

## 3. 한글화 방법

### ★ 방법 C: 코드로 한 번에 (추천, Loco 일일이 안 함)

이 레포에 **한글 라벨 mu-plugin**이 있음. 이걸 서버에만 올리면 끝남.

1. **파일 위치:** `wordpress-mu-plugins/wte-korean-labels.php`
2. **서버에 업로드:** SFTP로 `applications/auxegfkuug/public_html/wp-content/mu-plugins/wte-korean-labels.php` 에 올리기 (mu-plugins 폴더 없으면 생성).
3. **활성화 불필요:** mu-plugin은 자동 로드됨. 올리면 바로 적용.
4. **추가 문구:** `wte-korean-labels.php` 안 `$labels` 배열에 `'영어' => '한글'` 추가 후 다시 업로드.

자세한 업로드 방법: **`wordpress-mu-plugins/README.md`** 참고.

---

### 방법 A: WP Travel Engine — Labels 기능 (간단한 교체)

1. WordPress 관리자 로그인  
   → [앱 6265412 관리자](https://wordpress-1574100-6265412.cloudwaysapps.com/wp-admin/) (또는 실제 URL)
2. **WP Travel Engine** → **Settings** → **Display** → **Labels**
3. **Add Text** 클릭 후:
   - **Initial Text:** 원문 (예: `Transportation`)
   - **Modified Text:** 한글 (예: `교통편`)
4. 필요한 라벨만큼 반복 후 **Save Settings**

**장점:** 코드/번역 파일 건드리지 않음.  
**단점:** Labels에 노출된 문자열만 바꿀 수 있음. “Transportation” 등 트립 정보 라벨이 여기 있는지 메뉴에서 확인 필요.

---

### 방법 B: Loco Translate (플러그인·테마 전체)

1. 관리자 → **Loco Translate** → **Plugins** → **WP Travel Engine** 선택
2. **New language** → 언어 **Korean (한국어)** 선택 → 저장 위치 **Custom** 권장 → **Start Translating**
3. 상단 **Filter translations**에 영어 라벨 검색 (예: `Transportation`, `Accommodation`, `Maximum Altitude`, `Departure from`)
4. 각 문자열 선택 후 아래 **Translation** 칸에 한글 입력 후 **Save**

같은 방식으로 **Loco Translate** → **Themes**에서 사용 중인 테마(예: Travel Monster)를 선택해 탭 이름·버튼 등 나머지 영어를 한글로 채울 수 있습니다.

**장점:** 플러그인·테마에 있는 대부분의 고정 문자열 한글화 가능.  
**주의:** `%s`, `%d` 같은 placeholder는 그대로 두고, 문장만 한글로 바꿀 것.

---

## 4. 라벨 한글 대응표 (참고)

| 영어 라벨 | 한글 제안 |
|-----------|-----------|
| Transportation | 교통편 |
| Accommodation | 숙박 |
| Maximum Altitude | 최고 고도 |
| Departure from | 출발지 |
| Best season | 권장 시즌 |
| Tour type | 여행 유형 |
| Meals | 식사 |
| Language | 언어 |
| Fitness level | 난이도 |
| Group Size | 그룹 인원 |
| Minimum Age | 최소 연령 |
| Maximum Age | 최대 연령 |
| Check Availability | 예약 가능 여부 확인 |
| Overview | 개요 |
| Itinerary | 일정 |
| Cost | 비용 |
| FAQs | 자주 묻는 질문 |
| Map | 지도 |
| Gallery | 갤러리 |
| Video | 동영상 |

---

## 5. 확인 순서 요약

1. **Labels에 트립 라벨 있는지**  
   WP Travel Engine → Settings → Display → Labels에서 “Transportation”, “Accommodation” 등 검색/추가 가능한지 확인.
2. **Labels로 안 나오면**  
   Loco Translate → Plugins → WP Travel Engine → 한국어 번역에서 위 라벨 검색 후 한글로 입력.
3. **탭·버튼 등 나머지 영어**  
   Loco Translate에서 테마·플러그인 둘 다 한국어로 열어서 필요한 문자열만 번역.

이 구조를 기준으로 먼저 Labels에서 바꿀 수 있는 항목부터 적용한 뒤, 나머지는 Loco Translate로 처리하면 됩니다.
