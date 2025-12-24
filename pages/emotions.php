<?php
require_once __DIR__ . '/../includes/config.php';
$pageTitle = "기분으로 향 찾기 | DewScent";
?>
<!DOCTYPE html>
<html lang="ko">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?= htmlspecialchars($pageTitle) ?></title>
	<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600&family=Noto+Sans+KR:wght@200;300;400;500;600&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="../public/css/style.css?v=6">
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<main id="main" class="visible">
	<!-- 검색 섹션 (햄버거 메뉴 포함) -->
	<section class="search-section">
		<div class="search-wrapper">
			<input type="text" class="search-input" placeholder="찾으시는 향기를 검색하세요...">
			<button class="search-btn">검색</button>
		</div>
		<div class="hamburger" onclick="toggleMenu()">
			<span></span><span></span><span></span>
		</div>
	</section>

	<section class="emotion-page-section">
		<div class="page-container">
			<div class="emotion-page-header">
				<p class="emotion-page-label">FIND YOUR SCENT</p>
				<h1 class="emotion-page-title">오늘, 어떤 기분인가요?</h1>
				<p class="emotion-page-sub">감정에 맞는 향기를 추천해드릴게요</p>
			</div>

			<!-- 감정 카드 그리드 -->
			<div class="emotion-grid" id="emotionPageGrid">
				<!-- JavaScript로 동적 로드 -->
			</div>

			<!-- 선택된 감정의 추천 상품 -->
			<div id="emotionProductsSection" style="display:none;margin-top:4rem;">
				<div class="products-grid" id="emotionProductsGrid" style="margin-top:2rem;">
					<!-- 추천 상품이 여기에 표시됩니다 -->
				</div>
			</div>
		</div>
	</section>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<?php include __DIR__ . '/../includes/modals.php'; ?>

<script src="../public/js/api.js"></script>
<script src="../public/js/main.js"></script>
<script>
// URL에서 감정 키 가져오기
function getUrlEmotion() {
	const params = new URLSearchParams(window.location.search);
	return params.get('emotion') || '';
}

// 감정별 색상 매핑 (스켈레톤용) - main.js와 동일
function getEmotionColor(emotionKey) {
	const colorMap = {
		'calm': '#a8d5ba',        // 차분해지고 싶은 날 - 초록색
		'warm': '#FFE5CC',        // 따뜻함이 필요한 순간 - 파스텔 노랑/주황색
		'cozy': '#FFE5CC',        // 따뜻함 (cozy) - 파스텔 노랑/주황색
		'fresh': '#a8d5e2',       // 상쾌하게 시작하고 싶을 때 - 연한 파란색/청록색
		'romantic': '#f5d5e2',    // 설레는 마음을 담아 - 연한 핑크색
		'happy': '#f5e2a8',       // 행복한 기분 - 밝은 노란색
		'energetic': '#f5a8a8',  // 에너지 넘치는 - 밝은 오렌지/레드
		'sophisticated': '#a8a8d5', // 세련된 - 진한 보라/네이비
		'confident': '#d5a8a8'    // 자신감 있는 - 진한 레드/버건디
	};
	return colorMap[emotionKey] || '#e0e0e0'; // 기본 회색
}

// 감정 카드 스켈레톤 생성 (emotions.php 페이지용)
function renderEmotionPageSkeleton(grid, emotionKeys = ['calm', 'warm', 'fresh', 'romantic']) {
	grid.innerHTML = emotionKeys.map(emotionKey => {
		const color = getEmotionColor(emotionKey);
		const lighterColor = color + '80'; // 투명도 추가
		
		return `
			<div class="emotion-card" style="opacity:0.8;">
				<div class="emotion-visual" style="background:linear-gradient(90deg, ${color} 25%, ${lighterColor} 50%, ${color} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;min-height:120px;border-radius:50%;width:120px;height:120px;margin:0 auto 1rem;"></div>
				<h3 class="emotion-title" style="height:1.4em;background:linear-gradient(90deg, ${color}40 25%, ${lighterColor} 50%, ${color}40 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;width:80%;margin:0 auto 0.5rem;"></h3>
				<p class="emotion-desc" style="height:2.4em;background:linear-gradient(90deg, ${color}40 25%, ${lighterColor} 50%, ${color}40 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;width:90%;margin:0 auto;"></p>
			</div>
		`;
	}).join('');
	
	// 스켈레톤 애니메이션 스타일 추가 (한 번만)
	if (!document.getElementById('emotion-skeleton-style')) {
		const style = document.createElement('style');
		style.id = 'emotion-skeleton-style';
		style.textContent = `
			@keyframes skeleton-loading {
				0% { background-position: 200% 0; }
				100% { background-position: -200% 0; }
			}
		`;
		document.head.appendChild(style);
	}
}

// 감정 카드 로드
async function loadEmotionCards() {
	const grid = document.getElementById('emotionPageGrid');
	if (!grid) return;

	// 감정 카드는 스켈레톤 없이 바로 로드 (사용자 요청에 따라 제거)
	let emotions = [];
	if (typeof API !== 'undefined' && API.getActiveEmotions) {
		try {
			// 타임아웃 3초로 설정 (캐시를 사용하므로 빠를 것임)
			const timeoutPromise = new Promise((_, reject) => 
				setTimeout(() => reject(new Error('타임아웃')), 3000)
			);
			const result = await Promise.race([
				API.getActiveEmotions(),
				timeoutPromise
			]);
			console.log('[loadEmotionCards] 감정 로드 결과:', result);
			// 배열인지 확인 후 정렬
			if (Array.isArray(result)) {
				emotions = result.sort((a, b) => (a.order || 0) - (b.order || 0));
			} else if (result && typeof result === 'object') {
				// 객체인 경우 배열로 변환
				emotions = Object.values(result);
		emotions = emotions.sort((a, b) => (a.order || 0) - (b.order || 0));
			}
		} catch (e) {
			console.warn('[loadEmotionCards] 감정 로드 오류:', e.message);
			emotions = [];
		}
	}

	if (emotions.length === 0) {
		grid.innerHTML = '<p style="text-align:center;color:var(--light);padding:2rem;">관리자에서 감정 카드를 등록해주세요.</p>';
		return;
	}

	const currentEmotion = getUrlEmotion();

	grid.innerHTML = emotions.map(e => {
		const isActive = e.key === currentEmotion;
		// 감정 이미지 URL 처리 (메인 화면과 동일하게)
		const img = e.imageUrl || e.image || "";
		const hasImage = img && img.trim() && img !== "null" && img !== "NULL" && img.length > 10;
		return `
			<div class="emotion-card ${e.key} ${isActive ? 'active' : ''}" 
				 data-emotion="${e.key}" 
				 onclick="selectEmotion('${e.key}', ${JSON.stringify(e).replace(/"/g, '&quot;').replace(/'/g, '&#39;')})">
				<div class="emotion-visual lazy-image" ${hasImage ? `data-bg="${img.replace(/'/g, "&apos;")}"` : ''} style="${hasImage ? `background-size:cover !important;background-position:center !important;background-repeat:no-repeat !important;` : ''}"></div>
				<h3 class="emotion-title">${e.title}</h3>
				<p class="emotion-desc">${e.desc}</p>
			</div>
		`;
	}).join('');

	// lazy loading 초기화
	if (typeof initLazyLoading === 'function') {
		setTimeout(() => {
			initLazyLoading();
		}, 100);
	}

	// URL에 감정이 있으면 자동으로 선택
	if (currentEmotion) {
		const emotion = emotions.find(e => e.key === currentEmotion);
		if (emotion) {
			selectEmotion(currentEmotion, emotion);
		}
	}
}

// 감정 선택
async function selectEmotion(emotionKey, emotionData) {
	// URL 업데이트 (페이지 새로고침 없이)
	window.history.pushState({emotion: emotionKey}, '', `?emotion=${emotionKey}`);
	
	// 활성 카드 업데이트
	document.querySelectorAll('.emotion-card').forEach(card => {
		card.classList.remove('active');
		if (card.dataset.emotion === emotionKey) {
			card.classList.add('active');
		}
	});

	// 로딩 표시 먼저 표시 (즉시) - 상품 카드 스켈레톤 표시
	const section = document.getElementById('emotionProductsSection');
	const grid = document.getElementById('emotionProductsGrid');
	if (section) {
		section.style.display = 'block';
	}
	if (grid) {
		// 상품 카드 스켈레톤 표시 (10개, 감정별 색상)
		const emotionColor = getEmotionColor(emotionKey);
		const lighterColor = emotionColor + '80'; // 투명도 추가
		const lightestColor = emotionColor + '40'; // 더 연한 색상
		grid.className = 'products-grid';
		grid.innerHTML = Array(10).fill(0).map(() => `
			<div class="product-card" style="opacity:0.7;">
				<div class="product-image" style="background:linear-gradient(90deg, ${emotionColor} 25%, ${lighterColor} 50%, ${emotionColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;min-height:300px;border-radius:12px;"></div>
				<div class="product-info">
					<div style="height:1rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:40%;"></div>
					<div style="height:1.2rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:60%;"></div>
					<div style="height:1rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:50%;"></div>
					<div style="height:1.5rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-top:0.5rem;width:70%;"></div>
				</div>
			</div>
		`).join('');
		
		// 스켈레톤 애니메이션 스타일 추가 (한 번만)
		if (!document.getElementById('emotion-product-skeleton-style')) {
			const style = document.createElement('style');
			style.id = 'emotion-product-skeleton-style';
			style.textContent = `
				@keyframes skeleton-loading {
					0% { background-position: 200% 0; }
					100% { background-position: -200% 0; }
				}
			`;
			document.head.appendChild(style);
		}
	}

	// 추천 상품 로드 (제목은 상단 헤더에 고정, 중복 제거)
	await loadEmotionProducts(emotionKey, emotionData);
}

// 감정별 추천 상품 로드
async function loadEmotionProducts(emotionKey, emotionData) {
	const section = document.getElementById('emotionProductsSection');
	const grid = document.getElementById('emotionProductsGrid');

	if (!section || !grid) return;

	// 상단 헤더 제목 업데이트 (하나만 표시)
	const titleEl = document.querySelector('.emotion-page-title');
	const subEl = document.querySelector('.emotion-page-sub');
	if (titleEl) titleEl.textContent = emotionData.title || '오늘, 어떤 기분인가요?';
	if (subEl) subEl.textContent = emotionData.desc || '감정에 맞는 향기를 추천해드릴게요';

	// 🆕 캐시 초기화 및 확인
	if (typeof window === 'undefined') window = {};
	if (!window.emotionPageRecommendationsCache) {
		window.emotionPageRecommendationsCache = {};
	}
	
	// 7일 주기 시드 생성 (캐시 키에 포함)
	const now = new Date();
	const weekNumber = Math.floor(now.getTime() / (7 * 24 * 60 * 60 * 1000));
	const cacheKey = `${emotionKey}_${weekNumber}`;
	
	// 캐시 확인 (캐시 히트 시 즉시 표시)
	if (window.emotionPageRecommendationsCache[cacheKey] && Array.isArray(window.emotionPageRecommendationsCache[cacheKey]) && window.emotionPageRecommendationsCache[cacheKey].length > 0) {
		console.log('[loadEmotionProducts] 캐시된 추천 상품 사용:', cacheKey, window.emotionPageRecommendationsCache[cacheKey].length, '개');
		const cachedRecommendations = window.emotionPageRecommendationsCache[cacheKey];
		
		// 캐시된 데이터를 allProductsForModal에 저장
		if (typeof window !== 'undefined') {
			window.allProductsForModal = cachedRecommendations;
		}
		
		// 섹션 표시
	section.style.display = 'block';

		// 감정별 색상 가져오기 (렌더링용)
		const emotionColor = getEmotionColor(emotionKey);
		
		// 캐시된 상품 즉시 렌더링 (기존 렌더링 로직과 동일하게)
		const allProductsForModal = window.emotionsProducts || window.products || (typeof products !== 'undefined' ? products : []);
		grid.className = 'products-grid';
		grid.innerHTML = cachedRecommendations.map((product, index) => {
			const productIndex = allProductsForModal.findIndex(p => p && p.id === product.id);
			
			const img = product.imageUrl || product.image || "";
			const imageStyle = (() => {
				if (img && img.trim() && img !== "null" && img !== "NULL" && img.length > 10) {
					const imageUrl = img.startsWith("data:") ? img : `'${img}'`;
					return `background-image:url(${imageUrl}) !important;background-size:cover !important;background-position:center !important;background-color:transparent !important;`;
				}
				return "";
			})();
			
			// 품절 체크
			const isSoldOut = (() => {
				if (product.status === "품절") return true;
				if (product.variants && Array.isArray(product.variants) && product.variants.length > 0) {
					const hasStock = product.variants.some((v) => {
						if (v.stock == null || typeof v.stock !== "number") return true;
						return v.stock > 0;
					});
					return !hasStock;
				}
				return product.status !== "판매중";
			})();
			
			// 상품 모달 열기 핸들러 (기존 로직과 동일)
			const onClickHandler = productIndex >= 0 
				? `openProductModal(${productIndex})`
				: (typeof openProductModalById === 'function' ? `openProductModalById(${product.id})` : `alert('상품 정보를 불러올 수 없습니다.')`);
			
			return `
				<div class="product-card" onclick="${onClickHandler}">
					<div class="product-image" style="position:relative;${imageStyle}">
						${product.badge ? `<span class="product-badge">${product.badge}</span>` : ''}
						${isSoldOut ? `<div style="position:absolute;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);display:flex;align-items:center;justify-content:center;border-radius:12px;z-index:1;">
							<span style="background:var(--rose);color:#fff;padding:.5rem 1rem;border-radius:8px;font-weight:600;font-size:.9rem;">품절</span>
						</div>` : ''}
						<button class="product-wishlist" data-id="${product.id}" onclick="event.stopPropagation();toggleWishlist(this)">
							${typeof inWishlist !== 'undefined' && inWishlist(product.id) ? '♥' : '♡'}
						</button>
					</div>
					<div class="product-info">
						<p class="product-brand">DewScent</p>
						${product.category || product.type ? `<p class="product-category">${product.category || product.type}</p>` : ''}
						<p class="product-name">${product.name}</p>
						<div class="product-rating">
							<span class="stars">${'★'.repeat(Math.round(product.rating || 0))}</span>
							<span class="rating-count">(${product.reviews || 0})</span>
						</div>
						<p class="product-price">
							${product.variants && product.variants.length > 0 
								? `₩${(product.variants.find(v => v.is_default)?.price || product.variants[0].price || product.price).toLocaleString()}부터`
								: `₩${(product.price || 0).toLocaleString()}`
							}
						</p>
						${product.variants && product.variants.length > 0 
							? `<p style="font-size:.75rem;color:var(--light);margin-top:.25rem;">${product.variants.length}가지 용량</p>`
							: ''
						}
					</div>
				</div>
			`;
		}).join('');
		
		return; // 캐시 히트 시 즉시 반환
	}

	// 캐시 미스: 기존 로직 실행 (스켈레톤 표시)
	const emotionColor = getEmotionColor(emotionKey);
	const lighterColor = emotionColor + '80'; // 투명도 추가
	const lightestColor = emotionColor + '40'; // 더 연한 색상
	
	// 상품 카드 스켈레톤 표시 (10개, 감정별 색상) - 섹션은 아직 숨김 상태
	grid.className = 'products-grid';
	grid.innerHTML = Array(10).fill(0).map(() => `
		<div class="product-card" style="opacity:0.7;">
			<div class="product-image" style="background:linear-gradient(90deg, ${emotionColor} 25%, ${lighterColor} 50%, ${emotionColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;min-height:300px;border-radius:12px;"></div>
			<div class="product-info">
				<div style="height:1rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:40%;"></div>
				<div style="height:1.2rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:60%;"></div>
				<div style="height:1rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-bottom:0.5rem;width:50%;"></div>
				<div style="height:1.5rem;background:linear-gradient(90deg, ${lightestColor} 25%, ${lighterColor} 50%, ${lightestColor} 75%);background-size:200% 100%;animation:skeleton-loading 1.5s ease-in-out infinite;border-radius:4px;margin-top:0.5rem;width:70%;"></div>
			</div>
		</div>
	`).join('');
	
	// 스켈레톤 애니메이션 스타일 추가 (한 번만)
	if (!document.getElementById('emotion-product-skeleton-style')) {
		const style = document.createElement('style');
		style.id = 'emotion-product-skeleton-style';
		style.textContent = `
			@keyframes skeleton-loading {
				0% { background-position: 200% 0; }
				100% { background-position: -200% 0; }
			}
		`;
		document.head.appendChild(style);
	}

	// 감정 키워드 매핑 (서버 필터링용)
	const emotionKeywords = {
		'happy': ['상큼', '시트러스', '플로럴', '프레시', '라이트'],
		'calm': ['우디', '머스크', '화이트', '코튼', '클린'],
		'romantic': ['로즈', '플로럴', '파우더', '스위트', '머스크'],
		'energetic': ['시트러스', '민트', '그린', '프레시', '스파클링'],
		'sophisticated': ['우디', '앰버', '스파이시', '레더', '오리엔탈'],
		'fresh': ['아쿠아', '마린', '시트러스', '그린', '민트'],
		'cozy': ['바닐라', '앰버', '우디', '코튼', '머스크'],
		'confident': ['스파이시', '우디', '레더', '앰버', '오리엔탈']
	};
	
	const keywords = emotionKeywords[emotionKey] || [];
	const searchKeyword = keywords.length > 0 ? keywords[0] : ''; // 첫 번째 키워드로 서버 검색
	
	// 서버에서 필터링된 상품만 가져오기 (필요한 개수만)
	let productsArray = [];
	
	if (typeof API !== 'undefined' && API.getPublicProducts && searchKeyword) {
		try {
			console.log('[loadEmotionProducts] 서버에서 필터링된 상품 로드 중 (키워드:', searchKeyword, ', limit: 20)...');
			
			const timeoutPromise = new Promise((_, reject) => 
				setTimeout(() => reject(new Error('타임아웃')), 5000) // 5초로 증가
			);
			
			const result = await Promise.race([
				API.getPublicProducts({ search: searchKeyword, limit: 20, page: 1 }),
				timeoutPromise
			]);
			
			// 응답 형식 처리: { items, total } 또는 배열
			if (result && typeof result === 'object' && !Array.isArray(result)) {
				productsArray = result.items || [];
			} else if (Array.isArray(result)) {
				productsArray = result;
			}
			
			if (productsArray.length > 0) {
				console.log('[loadEmotionProducts] 서버 필터링 완료:', productsArray.length, '개');
			}
			
			// 서버 필터링 결과가 10개 미만이면 전체 상품에서 보충
			if (productsArray.length < 10) {
				console.warn('[loadEmotionProducts] 서버 필터링 결과가 부족합니다. 전체 상품에서 보충합니다.');
				
				try {
					const allProductsResult = await API.getPublicProducts({ limit: 100 });
					let allProducts = [];
					if (allProductsResult && typeof allProductsResult === 'object' && !Array.isArray(allProductsResult)) {
						allProducts = allProductsResult.items || [];
					} else if (Array.isArray(allProductsResult)) {
						allProducts = allProductsResult;
					}
					
					if (allProducts.length > 0) {
						// 기존 상품과 병합 (중복 제거)
						const existingIds = new Set(productsArray.map(p => p.id));
						const additionalProducts = allProducts.filter(p => !existingIds.has(p.id));
						productsArray = [...productsArray, ...additionalProducts];
						console.log('[loadEmotionProducts] 전체 상품과 병합:', productsArray.length, '개');
					}
				} catch (e2) {
					console.warn('[loadEmotionProducts] 전체 상품 로드 실패:', e2.message);
					// 캐시 데이터로 보충
					const existingProducts = window.emotionsProducts || window.products || (typeof products !== 'undefined' ? products : []);
					if (existingProducts && existingProducts.length > 0) {
						const existingIds = new Set(productsArray.map(p => p.id));
						const additionalProducts = existingProducts.filter(p => !existingIds.has(p.id));
						productsArray = [...productsArray, ...additionalProducts];
						console.log('[loadEmotionProducts] 캐시 데이터로 보충:', productsArray.length, '개');
					}
				}
			}
		} catch (e) {
			console.warn('[loadEmotionProducts] 서버 필터링 실패, 캐시 데이터 사용:', e.message);
			// 캐시 데이터로 fallback
			const existingProducts = window.emotionsProducts || window.products || (typeof products !== 'undefined' ? products : []);
			if (existingProducts && existingProducts.length > 0) {
				productsArray = existingProducts;
				console.log('[loadEmotionProducts] 캐시 데이터 사용:', productsArray.length, '개');
			}
		}
	} else {
		// API가 없거나 키워드가 없으면 전체 상품 로드
		try {
			const allProductsResult = await API.getPublicProducts({ limit: 100 });
			if (allProductsResult && typeof allProductsResult === 'object' && !Array.isArray(allProductsResult)) {
				productsArray = allProductsResult.items || [];
			} else if (Array.isArray(allProductsResult)) {
				productsArray = allProductsResult;
			}
			console.log('[loadEmotionProducts] 전체 상품 로드 (API 없음):', productsArray.length, '개');
		} catch (e) {
			// 캐시 데이터 사용
			const existingProducts = window.emotionsProducts || window.products || (typeof products !== 'undefined' ? products : []);
			if (existingProducts && existingProducts.length > 0) {
				productsArray = existingProducts;
				console.log('[loadEmotionProducts] 캐시 데이터 사용 (API 없음):', productsArray.length, '개');
			}
		}
	}
	
	if (!productsArray || productsArray.length === 0) {
		console.error('[loadEmotionProducts] 상품 데이터를 로드할 수 없습니다.');
		// 에러 메시지 표시
		grid.innerHTML = '<div style="grid-column:1/-1;display:flex;align-items:center;justify-content:center;min-height:300px;padding:4rem 2rem;"><div style="text-align:center;"><p style="color:var(--mid);font-size:1rem;margin-bottom:0.5rem;">상품을 불러올 수 없습니다</p><p style="color:var(--light);font-size:0.9rem;">잠시 후 다시 시도해주세요.</p></div></div>';
		section.style.display = 'block';
		return;
	}

	// 관리자 추천 조회 제거 (로딩 속도 개선을 위해)
	// 자동 추천만 사용하여 빠른 응답 제공
	let adminRecommendations = [];
	console.log('[loadEmotionProducts] 관리자 추천 조회 건너뜀 (자동 추천만 사용)');

	let recommendations = [];
	
	// 자동 추천 생성 (관리자 추천 조회 제거로 빠른 로딩)
	console.log('[loadEmotionProducts] 감정별 맞춤 추천 생성, 감정 키:', emotionKey);
	
	if (productsArray && productsArray.length > 0) {
		// 감정 키워드는 이미 위에서 정의됨 (재사용)
		// weekNumber는 이미 위에서 계산됨 (캐시 키 생성 시 사용), 재사용
		const emotionSeed = emotionKey.split('').reduce((acc, char, idx) => acc + char.charCodeAt(0) * (idx + 1), 0);
		const seed = weekNumber * 10000 + emotionSeed;
			
			// 시드 기반 랜덤 함수
			let randomSeed = seed;
			const seededRandom = () => {
				randomSeed = (randomSeed * 9301 + 49297) % 233280;
				return randomSeed / 233280;
			};
			
			// 키워드 기반 필터링
			let keywordMatchedProducts = [];
			if (keywords.length > 0) {
				keywordMatchedProducts = productsArray.filter(p => {
					const fragranceType = (p.fragrance_type || p.fragranceType || '').toLowerCase();
					const desc = (p.desc || '').toLowerCase();
					const name = (p.name || '').toLowerCase();
					const searchText = `${fragranceType} ${desc} ${name}`;
					return keywords.some(keyword => searchText.includes(keyword.toLowerCase()));
				});
				console.log('[loadEmotionProducts] 키워드 매칭 상품:', keywordMatchedProducts.length, '개');
			}
			
			// 키워드 매칭 상품이 없거나 적으면 전체 상품에서 선택
			const sourceProducts = keywordMatchedProducts.length >= 4 ? keywordMatchedProducts : productsArray;
			
			// 키워드 매칭 상품을 시드 기반 셔플
			const shuffledSource = [...sourceProducts];
			for (let i = shuffledSource.length - 1; i > 0; i--) {
				const j = Math.floor(seededRandom() * (i + 1));
				[shuffledSource[i], shuffledSource[j]] = [shuffledSource[j], shuffledSource[i]];
			}
			
			// 셔플된 상품에서 최대 10개 선택
			let selectedProducts = shuffledSource.slice(0, 10);
			
			// ID 중복 제거
			const uniqueProducts = [];
			const seenIds = new Set();
			selectedProducts.forEach(p => {
				if (!seenIds.has(p.id)) {
					seenIds.add(p.id);
					uniqueProducts.push(p);
				}
			});
			
			recommendations = uniqueProducts.slice(0, 10);
			
			console.log('[loadEmotionProducts] 자동 추천 상품:', recommendations.length, '개 (목표: 10개)');
			
			// 🆕 추천 상품을 캐시에 저장 (다음 클릭 시 즉시 표시)
			if (typeof window !== 'undefined' && recommendations.length > 0) {
				if (!window.emotionPageRecommendationsCache) {
					window.emotionPageRecommendationsCache = {};
				}
				window.emotionPageRecommendationsCache[cacheKey] = recommendations;
				console.log('[loadEmotionProducts] 추천 상품 캐시 저장:', cacheKey);
			}
			
			// recommendations를 allProductsForModal에 저장하여 openProductModalById에서 사용할 수 있도록
			if (typeof window !== 'undefined') {
				window.allProductsForModal = recommendations;
			}
		} else {
			console.warn('[loadEmotionProducts] 상품 배열이 비어있습니다. 자동 추천을 생성할 수 없습니다.');
		}

	console.log('[loadEmotionProducts] 최종 recommendations:', recommendations.length, '개');

	// 상품 그리드 초기화 (디퓨저 이미지가 먼저 뜨는 것을 방지)
	grid.innerHTML = '';

	if (!recommendations || recommendations.length === 0) {
		section.style.display = 'block';
		grid.innerHTML = `
			<div style="grid-column:1/-1;display:flex;align-items:center;justify-content:center;min-height:400px;padding:4rem 2rem;">
				<div style="text-align:center;max-width:500px;">
					<p style="font-size:1.3rem;color:var(--sage);margin-bottom:.8rem;font-weight:500;font-family:'Cormorant Garamond',serif;">상품을 준비중 입니다</p>
					<p style="font-size:.95rem;color:var(--light);line-height:1.6;">곧 새로운 상품을 만나보실 수 있습니다.</p>
				</div>
			</div>
		`;
		return;
	}

	// 섹션 표시 (로딩 완료 후)
	section.style.display = 'block';

	// 상품 그리드 렌더링 (emotions.php 전용 저장소 우선 사용)
	const allProductsForModal = window.emotionsProducts || window.products || (typeof products !== 'undefined' ? products : []);
	grid.innerHTML = recommendations.map((product, index) => {
		const productIndex = allProductsForModal.findIndex(p => p && p.id === product.id);
		
		const img = product.imageUrl || product.image || "";
		const imageStyle = (() => {
			if (img && img.trim() && img !== "null" && img !== "NULL" && img.length > 10) {
				const imageUrl = img.startsWith("data:") ? img : `'${img}'`;
				return `background-image:url(${imageUrl}) !important;background-size:cover !important;background-position:center !important;background-color:transparent !important;`;
			}
			return "";
		})();
		
		// 품절 체크
		const isSoldOut = (() => {
			if (product.status === "품절") return true;
			if (product.variants && Array.isArray(product.variants) && product.variants.length > 0) {
				const hasStock = product.variants.some((v) => {
					if (v.stock == null || typeof v.stock !== "number") return true;
					return v.stock > 0;
				});
				return !hasStock;
			}
			return product.status !== "판매중";
		})();
		
		// 상품 모달 열기 핸들러
		const onClickHandler = productIndex >= 0 
			? `openProductModal(${productIndex})`
			: (typeof openProductModalById === 'function' ? `openProductModalById(${product.id})` : `alert('상품 정보를 불러올 수 없습니다.')`);
		
		return `
			<div class="product-card" onclick="${onClickHandler}">
				<div class="product-image" style="position:relative;${imageStyle}">
					${product.badge ? `<span class="product-badge">${product.badge}</span>` : ''}
					${isSoldOut ? `<div style="position:absolute;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);display:flex;align-items:center;justify-content:center;border-radius:12px;z-index:1;">
						<span style="background:var(--rose);color:#fff;padding:.5rem 1rem;border-radius:8px;font-weight:600;font-size:.9rem;">품절</span>
					</div>` : ''}
					<button class="product-wishlist" data-id="${product.id}" onclick="event.stopPropagation();toggleWishlist(this)">
						${typeof inWishlist !== 'undefined' && inWishlist(product.id) ? '♥' : '♡'}
					</button>
				</div>
				<div class="product-info">
					<p class="product-brand">DewScent</p>
					${product.category || product.type ? `<p class="product-category">${product.category || product.type}</p>` : ''}
					<p class="product-name">${product.name}</p>
					<div class="product-rating">
						<span class="stars">${'★'.repeat(Math.round(product.rating || 0))}</span>
						<span class="rating-count">(${product.reviews || 0})</span>
					</div>
					<p class="product-price">
						${product.variants && product.variants.length > 0 
							? `₩${(product.variants.find(v => v.is_default)?.price || product.variants[0].price || product.price).toLocaleString()}부터`
							: `₩${(product.price || 0).toLocaleString()}`
						}
					</p>
					${product.variants && product.variants.length > 0 
						? `<p style="font-size:.75rem;color:var(--light);margin-top:.25rem;">${product.variants.length}가지 용량</p>`
						: ''
					}
				</div>
			</div>
		`;
	}).join('');
}

// 페이지 로드 시 초기화
(async function init() {
	// emotionProductsGrid 초기화 (디퓨저 이미지가 먼저 뜨는 것을 방지)
	const grid = document.getElementById('emotionProductsGrid');
	const section = document.getElementById('emotionProductsSection');
	if (grid) {
		grid.innerHTML = ''; // 초기 상태를 비워둠
	}
	if (section) {
		section.style.display = 'none'; // 섹션 숨김
	}
	
	// main.js의 initProducts()가 실행되지 않도록 플래그 설정
	// (emotions.php에서는 자체 초기화를 사용하므로)
	if (typeof window !== 'undefined') {
		window.productsInitialized = true; // initProducts() 중복 실행 방지
		// emotions.php 전용 상품 데이터 저장소 초기화 (main.js와 완전 분리)
		if (!window.emotionsProducts) {
			window.emotionsProducts = null;
		}
	}
	
	// 감정 카드를 먼저 로드 (즉시 표시)
	// 상품은 감정 선택 시 로드되므로 여기서는 로드하지 않음 (빠른 초기 렌더링)
	await loadEmotionCards();
	
	// 백그라운드에서 상품 데이터 미리 로드 (emotions.php 전용 저장소에 저장)
	// main.js의 window.products와 완전히 독립적으로 관리
	// 감정 카드 로드 후 백그라운드에서 로드하여 다음 클릭 시 빠르게 표시
	if (!window.emotionsProducts || !Array.isArray(window.emotionsProducts) || window.emotionsProducts.length < 10) {
		// window.products가 이미 있으면 사용 (읽기 전용)
		if (window.products && Array.isArray(window.products) && window.products.length >= 10) {
			window.emotionsProducts = window.products;
			console.log('[init] window.products를 emotionsProducts에 복사:', window.emotionsProducts.length, '개');
		} else if (typeof API !== 'undefined' && API.getPublicProducts) {
			// 백그라운드 로드 (타임아웃 없이 직접 호출)
			API.getPublicProducts({}).then(allProducts => {
				if (Array.isArray(allProducts) && allProducts.length > 0) {
					window.emotionsProducts = allProducts.filter(p => p.status === '판매중' || !p.status);
					console.log('[init] emotions.php 백그라운드 상품 로드 완료:', window.emotionsProducts.length, '개');
				}
			}).catch(e => {
				console.warn('[init] emotions.php 백그라운드 상품 로드 실패:', e.message);
			});
		}
	}
})();
</script>

<style>
.emotion-page-section {
	padding: 4rem 2rem;
	min-height: 80vh;
}

.emotion-page-header {
	text-align: center;
	margin-bottom: 3rem;
}

.emotion-page-label {
	font-size: 0.85rem;
	letter-spacing: 2px;
	color: var(--sage);
	margin-bottom: 0.5rem;
	text-transform: uppercase;
}

.emotion-page-title {
	font-family: 'Cormorant Garamond', serif;
	font-size: 2.5rem;
	color: var(--dark);
	margin-bottom: 0.5rem;
}

.emotion-page-sub {
	font-size: 1rem;
	color: var(--mid);
}

.emotion-card.active {
	border: 2px solid var(--sage);
	background: var(--sage-bg);
}
</style>
</body>
</html>
