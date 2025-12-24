(function (w) {
  const USE_MOCK_API = false; // false로 두면 실제 API 엔드포인트로 연결
  const BASE_URL = (() => {
    const root = (w.DS_BASE_URL || "").replace(/\/$/, "");
    return root ? `${root}/api` : "/api";
  })();
  const PRODUCTS_KEY = "dewscent_admin_products"; // LocalStorage 키

  function delay(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
  }

  // 기본 상품 데이터 (초기 seed)
  const defaultProducts = [
    {
      id: 1,
      name: "새벽이슬",
      price: 42000,
      desc: "맑고 투명한 아침이슬의 향기",
      category: "향수",
      badge: "BEST",
      rating: 4.8,
      reviews: 128,
      stock: 50,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-01-01",
    },
    {
      id: 2,
      name: "포근한 오후",
      price: 38000,
      desc: "따뜻하고 포근한 우디 머스크",
      category: "향수",
      badge: "NEW",
      rating: 4.6,
      reviews: 89,
      stock: 35,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-01-05",
    },
    {
      id: 3,
      name: "벚꽃 산책",
      price: 45000,
      desc: "봄날의 벚꽃길을 걷는 듯한 향",
      category: "향수",
      badge: "",
      rating: 4.7,
      reviews: 156,
      stock: 20,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-01-10",
    },
    {
      id: 4,
      name: "비 온 뒤 숲",
      price: 48000,
      desc: "비 온 뒤 숲속의 청량한 공기",
      category: "향수",
      badge: "",
      rating: 4.5,
      reviews: 72,
      stock: 45,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-01-15",
    },
    {
      id: 5,
      name: "달빛 정원",
      price: 52000,
      desc: "밤에 피어나는 은은한 꽃향기",
      category: "향수",
      badge: "BEST",
      rating: 4.9,
      reviews: 203,
      stock: 15,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-01-20",
    },
    {
      id: 6,
      name: "코튼 브리즈",
      price: 35000,
      desc: "갓 빨래한 이불 같은 포근함",
      category: "바디미스트",
      badge: "",
      rating: 4.4,
      reviews: 95,
      stock: 60,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-02-01",
    },
    {
      id: 7,
      name: "레몬 버베나",
      price: 28000,
      desc: "상큼한 레몬과 허브의 조화",
      category: "바디미스트",
      badge: "NEW",
      rating: 4.3,
      reviews: 67,
      stock: 40,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-02-10",
    },
    {
      id: 8,
      name: "피오니 가든",
      price: 32000,
      desc: "화사한 작약 꽃다발의 향기",
      category: "디퓨저",
      badge: "",
      rating: 4.6,
      reviews: 112,
      stock: 25,
      status: "판매중",
      imageUrl: "",
      createdAt: "2025-02-15",
    },
  ];

  // LocalStorage에서 상품 가져오기 (없으면 기본값 저장)
  function getStoredProducts() {
    try {
      const stored = localStorage.getItem(PRODUCTS_KEY);
      if (stored) return JSON.parse(stored);
      // 최초 실행 시 기본 상품 저장
      localStorage.setItem(PRODUCTS_KEY, JSON.stringify(defaultProducts));
      return defaultProducts;
    } catch (e) {
      return defaultProducts;
    }
  }

  // LocalStorage에 상품 저장
  function setStoredProducts(products) {
    localStorage.setItem(PRODUCTS_KEY, JSON.stringify(products));
  }

  // 샘플 목업 데이터
  const mock = {
    profile: {
      id: 1,
      name: "홍길동",
      email: "hong@example.com",
      joinedAt: "2025-01-01",
      addresses: [
        {
          id: 1,
          label: "기본",
          recipient: "홍길동",
          address: "서울 강남구 테헤란로 123",
          phone: "010-1234-5678",
        },
      ],
    },
    orders: [
      {
        id: "ORD-2025001",
        total: 32000,
        status: "결제완료",
        orderedAt: "2025-01-15",
      },
      {
        id: "ORD-2025002",
        total: 87000,
        status: "배송중",
        orderedAt: "2025-02-02",
      },
    ],
    users: [
      {
        id: 1,
        name: "홍길동",
        email: "hong@example.com",
        joinedAt: "2025-01-01",
        status: "active",
      },
      {
        id: 2,
        name: "김영희",
        email: "kim@example.com",
        joinedAt: "2025-02-10",
        status: "active",
      },
    ],
    adminOrders: [
      {
        id: "ORD-2025001",
        customer: "홍길동",
        total: 32000,
        status: "결제완료",
        orderedAt: "2025-01-15",
      },
      {
        id: "ORD-2025002",
        customer: "김영희",
        total: 87000,
        status: "배송중",
        orderedAt: "2025-02-02",
      },
    ],
  };

  async function getJSON(path, opts = {}) {
    // BASE_URL이 이미 /api를 포함하므로, path에서 /api 제거
    // 하지만 path가 /api/로 시작하면 제거, 아니면 그대로 사용
    if (path.startsWith("/api/")) {
      path = path.substring(5); // '/api/' 제거 (인덱스 5부터)
    } else if (path.startsWith("/api")) {
      path = path.substring(4); // '/api' 제거 (인덱스 4부터)
    }
    // path가 /로 시작하지 않으면 / 추가
    if (!path.startsWith("/")) {
      path = "/" + path;
    }
    // BASE_URL과 path를 합쳐서 최종 URL 생성
    const finalUrl = `${BASE_URL}${path}`;

    // 타임아웃 설정 (10초 - Dothome 환경 고려)
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 10000);

    try {
      const res = await fetch(finalUrl, {
        credentials: "include",
        headers: { "Content-Type": "application/json" },
        signal: controller.signal,
        ...opts,
      });
      clearTimeout(timeoutId);

      // HTTP 에러 상태 코드 처리
      if (!res.ok) {
        let errorData;
        try {
          errorData = await res.json();
        } catch (e) {
          errorData = {
            error: `HTTP ${res.status}: ${res.statusText}`,
            message: res.statusText,
          };
        }
        const error = new Error(
          errorData.message || errorData.error || `HTTP ${res.status}`
        );
        error.status = res.status;
        error.data = errorData;
        throw error;
      }

      if (!res.ok) {
        let errorMessage = `API Error: ${res.status}`;
        try {
          const errorData = await res.json();
          if (errorData.message) {
            errorMessage = errorData.message;
          }
        } catch (e) {
          // JSON 파싱 실패 시 기본 메시지 사용
        }
        const error = new Error(errorMessage);
        error.status = res.status;
        throw error;
      }
      return await res.json();
    } catch (err) {
      clearTimeout(timeoutId);
      if (err.name === "AbortError") {
        throw new Error("요청 시간 초과 (10초)");
      }
      throw err;
    }
  }

  async function postJSON(path, data, opts = {}) {
    // BASE_URL이 이미 /api를 포함하므로, path에서 /api 제거
    if (path.startsWith("/api/")) {
      path = path.substring(5);
    } else if (path.startsWith("/api")) {
      path = path.substring(4);
    }
    // path가 /로 시작하지 않으면 / 추가
    if (!path.startsWith("/")) {
      path = "/" + path;
    }
    // BASE_URL과 path를 합쳐서 최종 URL 생성
    const finalUrl = `${BASE_URL}${path}`;

    // 타임아웃 설정 (10초)
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 10000);

    try {
      const res = await fetch(finalUrl, {
        method: "POST",
        credentials: "include",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data),
        signal: controller.signal,
        ...opts,
      });
      clearTimeout(timeoutId);

      const ct = res.headers.get("content-type") || "";

      if (!res.ok) {
        const txt = await res.text();
        console.error(
          "[POST FAIL]",
          finalUrl,
          res.status,
          ct,
          txt.slice(0, 800)
        );
        throw new Error(`HTTP ${res.status}`);
      }

      if (ct.includes("application/json")) {
        return await res.json();
      }

      const txt = await res.text();
      console.warn("[POST NON-JSON OK]", finalUrl, ct, txt.slice(0, 800));
      return txt;
    } catch (err) {
      clearTimeout(timeoutId);
      if (err.name === "AbortError") {
        throw new Error("요청 시간 초과 (10초)");
      }
      throw err;
    }
  }

  async function putJSON(path, data, opts = {}) {
    // BASE_URL이 이미 /api를 포함하므로, path에서 /api 제거
    if (path.startsWith("/api/")) {
      path = path.substring(5);
    } else if (path.startsWith("/api")) {
      path = path.substring(4);
    }
    // path가 /로 시작하지 않으면 / 추가
    if (!path.startsWith("/")) {
      path = "/" + path;
    }
    // BASE_URL과 path를 합쳐서 최종 URL 생성
    const finalUrl = `${BASE_URL}${path}`;

    // 타임아웃 설정
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 10000);

    try {
      const res = await fetch(finalUrl, {
        method: "PUT",
        credentials: "include",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data),
        signal: controller.signal,
        ...opts,
      });
      clearTimeout(timeoutId);
      if (!res.ok) {
        let errorMessage = `API Error: ${res.status}`;
        try {
          const text = await res.text();
          try {
            const errorData = JSON.parse(text);
            if (errorData.message) {
              errorMessage = errorData.message;
            }
          } catch (parseError) {
            // JSON 파싱 실패 시 원본 텍스트 사용 (서버 오류 메시지일 수 있음)
            if (text && text.trim()) {
              errorMessage = text.substring(0, 200); // 최대 200자까지만
            }
            console.error(
              "[putJSON] JSON 파싱 실패, 원본 응답:",
              text.substring(0, 500)
            );
          }
        } catch (e) {
          console.error("[putJSON] 응답 읽기 실패:", e);
        }
        const error = new Error(errorMessage);
        error.status = res.status;
        throw error;
      }
      return await res.json();
    } catch (err) {
      clearTimeout(timeoutId);
      if (err.name === "AbortError") {
        throw new Error("요청 시간 초과 (10초)");
      }
      throw err;
    }
  }

  async function patchJSON(path, data, opts = {}) {
    // BASE_URL이 이미 /api를 포함하므로, path에서 /api 제거
    if (path.startsWith("/api/")) {
      path = path.substring(5);
    } else if (path.startsWith("/api")) {
      path = path.substring(4);
    }
    // path가 /로 시작하지 않으면 / 추가
    if (!path.startsWith("/")) {
      path = "/" + path;
    }
    // BASE_URL과 path를 합쳐서 최종 URL 생성
    const finalUrl = `${BASE_URL}${path}`;

    // 타임아웃 설정
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 10000);

    try {
      const res = await fetch(finalUrl, {
        method: "PATCH",
        credentials: "include",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data),
        signal: controller.signal,
        ...opts,
      });
      clearTimeout(timeoutId);

      // 응답 본문 확인
      const text = await res.text();
      let jsonData;

      try {
        jsonData = text ? JSON.parse(text) : {};
      } catch (e) {
        console.error("[API] JSON 파싱 실패:", text, e);
        const error = new Error(
          "서버 응답 오류가 발생했습니다. 잠시 후 다시 시도해주세요."
        );
        error.status = res.status;
        throw error;
      }

      if (!res.ok) {
        let errorMessage = jsonData.message || `API Error: ${res.status}`;
        const error = new Error(errorMessage);
        error.status = res.status;
        throw error;
      }

      return jsonData;
    } catch (err) {
      clearTimeout(timeoutId);
      if (err.name === "AbortError") {
        throw new Error("요청 시간 초과 (10초)");
      }
      throw err;
    }
  }

  async function deleteJSON(path, opts = {}) {
    // BASE_URL이 이미 /api를 포함하므로, path에서 /api 제거
    if (path.startsWith("/api/")) {
      path = path.substring(5);
    } else if (path.startsWith("/api")) {
      path = path.substring(4);
    }
    // path가 /로 시작하지 않으면 / 추가
    if (!path.startsWith("/")) {
      path = "/" + path;
    }
    // BASE_URL과 path를 합쳐서 최종 URL 생성
    const finalUrl = `${BASE_URL}${path}`;

    // 타임아웃 설정
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 10000);

    try {
      const res = await fetch(finalUrl, {
        method: "DELETE",
        credentials: "include",
        signal: controller.signal,
        ...opts,
      });
      clearTimeout(timeoutId);
      if (!res.ok) {
        let errorMessage = `API Error: ${res.status}`;
        try {
          const text = await res.text();
          try {
            const errorData = JSON.parse(text);
            if (errorData.message) {
              errorMessage = errorData.message;
            }
          } catch (parseError) {
            if (text && text.trim()) {
              errorMessage = text.substring(0, 200);
            }
          }
        } catch (e) {
          console.error("[deleteJSON] 응답 읽기 실패:", e);
        }
        const error = new Error(errorMessage);
        error.status = res.status;
        throw error;
      }
      return await res.json();
    } catch (err) {
      clearTimeout(timeoutId);
      if (err.name === "AbortError") {
        throw new Error("요청 시간 초과 (10초)");
      }
      throw err;
    }
  }

  // 공개 API (목업/실API 스위치)
  async function getProfile() {
    if (USE_MOCK_API) {
      await delay(200);
      return mock.profile;
    }
    return await getJSON("/me");
  }

  async function getOrders(opts) {
    if (USE_MOCK_API) {
      await delay(200);
      const from = opts?.from ? new Date(opts.from) : null;
      const to = opts?.to ? new Date(opts.to) : null;
      if (!from && !to) return mock.orders;
      return (mock.orders || []).filter((o) => {
        const d = new Date(o.orderedAt);
        if (from && d < from) return false;
        if (to) {
          const toEnd = new Date(to);
          toEnd.setHours(23, 59, 59, 999);
          if (d > toEnd) return false;
        }
        return true;
      });
    }
    const params = new URLSearchParams();
    if (opts?.from) params.set("from", opts.from);
    if (opts?.to) params.set("to", opts.to);
    const qs = params.toString();
    return await getJSON(`/save_order.php${qs ? "?" + qs : ""}`);
  }

  async function getUsers() {
    if (USE_MOCK_API) {
      await delay(200);
      return mock.users;
    }
    // /api/admin/users.php 경로로 호출
    return await getJSON("/api/admin/users.php");
  }

  // ========== 문의 API ==========
  async function getInquiries() {
    if (USE_MOCK_API) {
      await delay(200);
      return mock.inquiries || [];
    }
    return await getJSON("/inquiries.php");
  }

  async function createInquiry(data) {
    if (USE_MOCK_API) {
      await delay(200);
      const newInquiry = {
        id: Date.now(),
        ...data,
        status: "waiting",
        createdAt: new Date().toISOString().split("T")[0],
      };
      return { ok: true, inquiry: newInquiry };
    }
    return await postJSON("/inquiries.php", data);
  }

  async function updateInquiryAnswer(id, answer) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true };
    }
    return await getJSON("/inquiries.php", {
      method: "PUT",
      body: JSON.stringify({ id, answer }),
    });
  }

  // ========== 리뷰 API ==========
  async function getReviews(productId) {
    if (USE_MOCK_API) {
      await delay(200);
      return mock.reviews?.[productId] || [];
    }
    // productId가 null이면 모든 리뷰 조회 (관리자용)
    const url = productId
      ? `/reviews.php?product_id=${productId}`
      : `/reviews.php`;
    return await getJSON(url);
  }

  async function createReview(productId, data) {
    if (USE_MOCK_API) {
      await delay(200);
      const newReview = {
        id: Date.now(),
        productId,
        ...data,
        date: new Date().toISOString().split("T")[0],
      };
      return { ok: true, review: newReview };
    }
    return await postJSON(`/reviews.php?product_id=${productId}`, data);
  }

  async function deleteReview(productId, reviewId = null) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true };
    }
    // reviewId가 있으면 특정 리뷰 삭제, 없으면 해당 상품의 모든 리뷰 삭제
    const url = reviewId
      ? `/reviews.php?product_id=${productId}&review_id=${reviewId}`
      : `/reviews.php?product_id=${productId}`;
    return await getJSON(url, {
      method: "DELETE",
    });
  }

  async function getAdminOrders() {
    if (USE_MOCK_API) {
      await delay(200);
      return mock.adminOrders;
    }
    return await getJSON("/save_order.php");
  }

  // 최소 테스트: WAF 차단 여부 확인
  async function testOrderEndpoint() {
    try {
      const res = await fetch(`${BASE_URL}/save_order.php`, {
        method: "POST",
        credentials: "include",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ ping: 1 }),
      });
      const txt = await res.text();
      console.log(
        "[testOrderEndpoint]",
        res.status,
        res.headers.get("content-type"),
        txt
      );
      return { ok: res.ok, status: res.status, response: txt };
    } catch (err) {
      console.error("[testOrderEndpoint] Error:", err);
      return { ok: false, error: err.message };
    }
  }

  async function createOrder(orderData) {
    if (USE_MOCK_API) {
      await delay(300);
      return {
        ok: true,
        orderId: Date.now(),
        orderNumber: orderData.id || orderData.orderNumber || orderData.on,
      };
    }

    // WAF 우회: A 방법 - 중립적 키로 JSON 전송 (이미 orderData가 중립적 키로 변환됨)
    return await postJSON("/save_order.php", orderData);
  }

  async function updateOrderStatus(orderNumber, status) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true, message: "주문 상태가 변경되었습니다." };
    }
    return await putJSON("/save_order.php", { orderNumber, status });
  }

  async function requestOrderCancel(orderNumber, reason = "") {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true, message: "취소 요청이 접수되었습니다." };
    }
    return await patchJSON("/save_order.php", {
      orderNumber,
      action: "cancel_request",
      reason,
    });
  }

  async function confirmPayment(orderNumber) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true, message: "결제가 확인되었습니다." };
    }
    return await patchJSON("/save_order.php", {
      orderNumber,
      action: "confirm_payment",
    });
  }

  async function approveCancel(orderNumber) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true, message: "주문 취소가 승인되었습니다." };
    }
    return await patchJSON("/save_order.php", {
      orderNumber,
      action: "approve_cancel",
    });
  }

  async function rejectCancel(orderNumber) {
    if (USE_MOCK_API) {
      await delay(200);
      return { ok: true, message: "취소 요청이 거부되었습니다." };
    }
    return await patchJSON("/save_order.php", {
      orderNumber,
      action: "reject_cancel",
    });
  }

  // ========== 상품 CRUD ==========

  // 상품 목록 조회 (관리자용 - 모든 상품 조회)
  async function getProducts() {
    if (USE_MOCK_API) {
      await delay(100);
      return getStoredProducts();
    }
    // 관리자 페이지에서는 모든 상품 조회 (admin=true 파라미터 전달)
    const result = await getJSON("/products.php?admin=true");

    // 응답 형식 처리: { items, total, page, limit } 또는 배열 (하위 호환)
    if (result && typeof result === "object" && !Array.isArray(result)) {
      // 새로운 형식: { items, total, page, limit }
      return result.items || [];
    }
    // 기존 형식: 배열
    return Array.isArray(result) ? result : [];
  }

  // 상품 단일 조회
  async function getProduct(id) {
    if (USE_MOCK_API) {
      await delay(50);
      const products = getStoredProducts();
      return products.find((p) => p.id === id) || null;
    }
    return await getJSON(`/products.php/${id}`);
  }

  // 상품 등록
  async function createProduct(data) {
    if (USE_MOCK_API) {
      await delay(100);
      const products = getStoredProducts();
      const newId =
        products.length > 0 ? Math.max(...products.map((p) => p.id)) + 1 : 1;
      const newProduct = {
        id: newId,
        name: data.name || "",
        price: parseInt(data.price) || 0,
        desc: data.desc || "",
        category: data.category || "향수",
        badge: data.badge || "",
        rating: parseFloat(data.rating) || 0,
        reviews: parseInt(data.reviews) || 0,
        stock: parseInt(data.stock) || 0,
        status: data.status || "판매중",
        imageUrl: data.imageUrl || "",
        createdAt: new Date().toISOString().split("T")[0],
      };
      products.unshift(newProduct); // 맨 앞에 추가
      setStoredProducts(products);
      return newProduct;
    }
    return await getJSON("/products.php", {
      method: "POST",
      body: JSON.stringify(data),
    });
  }

  // 상품 수정
  async function updateProduct(id, data) {
    if (USE_MOCK_API) {
      await delay(100);
      const products = getStoredProducts();
      const idx = products.findIndex((p) => p.id === id);
      if (idx === -1) throw new Error("상품을 찾을 수 없습니다.");
      products[idx] = { ...products[idx], ...data, id }; // id는 변경 불가
      setStoredProducts(products);
      return products[idx];
    }
    return await getJSON(`/products.php/${id}`, {
      method: "PUT",
      body: JSON.stringify(data),
    });
  }

  // 상품 삭제
  async function deleteProduct(id) {
    if (USE_MOCK_API) {
      await delay(100);
      const products = getStoredProducts();
      const filtered = products.filter((p) => p.id !== id);
      setStoredProducts(filtered);
      return { success: true };
    }
    return await getJSON(`/products.php/${id}`, {
      method: "DELETE",
    });
  }

  // 프론트엔드용 상품 목록 (판매중인 것만, 페이징 지원, 캐싱 추가)
  let productsCache = null;
  let productsCacheTime = 0;
  const PRODUCTS_CACHE_DURATION = 180000; // 3분 캐시 (로딩 속도 개선)

  async function getPublicProducts(options = {}) {
    if (USE_MOCK_API) {
      await delay(50);
      const products = getStoredProducts().filter((p) => p.status === "판매중");
      // 페이징 적용
      if (options.limit) {
        const offset = options.offset || 0;
        return products.slice(offset, offset + options.limit);
      }
      return products;
    }

    // 캐싱 로직 (페이징 옵션이 없을 때만 캐시 사용)
    const now = Date.now();
    if (
      !options.limit &&
      productsCache &&
      now - productsCacheTime < PRODUCTS_CACHE_DURATION
    ) {
      console.log("[getPublicProducts] 캐시된 상품 데이터 사용");
      return productsCache;
    }

    // 페이징 및 필터링 파라미터 추가
    const params = new URLSearchParams();
    if (options.limit) params.append("limit", options.limit);
    if (options.offset) params.append("offset", options.offset);
    if (options.page) params.append("page", options.page);
    if (options.category) params.append("category", options.category);
    if (options.fragrance) params.append("fragrance", options.fragrance);
    if (options.filter) params.append("filter", options.filter);
    if (options.search) params.append("search", options.search);
    if (options.sort) params.append("sort", options.sort);
    if (options.featured !== undefined)
      params.append("featured", options.featured ? "1" : "0");
    const queryString = params.toString();
    const result = await getJSON(
      `/products.php${queryString ? "?" + queryString : ""}`
    );

    // API 응답 형식: { items, total, page, limit } 또는 기존 배열 형식 (호환성)
    let productsArray = [];
    let totalCount = 0;

    if (result && typeof result === "object" && !Array.isArray(result)) {
      // 새로운 형식: { items, total, page, limit }
      productsArray = result.items || [];
      totalCount = result.total || 0;
    } else if (Array.isArray(result)) {
      // 기존 형식: 배열 (하위 호환성)
      productsArray = result;
      totalCount = result.length;
    }

    // 캐시 저장 (페이징 옵션이 없을 때만, 전체 목록일 때)
    if (
      !options.limit &&
      !options.page &&
      !options.category &&
      !options.fragrance &&
      !options.filter &&
      !options.search &&
      !options.featured
    ) {
      if (Array.isArray(productsArray) && productsArray.length > 0) {
        productsCache = productsArray;
        productsCacheTime = now;
        console.log(
          "[getPublicProducts] 상품 데이터 캐시 저장:",
          productsArray.length,
          "개"
        );
      }
    }

    // 새로운 형식으로 반환하거나, 기존 형식 유지 (호환성)
    if (result && typeof result === "object" && !Array.isArray(result)) {
      return result; // { items, total, page, limit } 형식 그대로 반환
    }

    return productsArray; // 기존 배열 형식
  }

  // 상품 캐시 초기화 함수
  function clearProductsCache() {
    productsCache = null;
    productsCacheTime = 0;
  }

  // ========== 배너/캐러셀 관리 ==========
  let bannersCache = null;
  let bannersCacheTime = 0;
  const BANNERS_CACHE_DURATION = 60000; // 1분 캐시

  const defaultBanners = [
    {
      id: 1,
      title: "나에게 맞는 향기 찾기",
      subtitle: "3분 향기 테스트로 나만의 향을 발견하세요",
      link: "#fragrance-test",
      imageUrl: "",
      order: 1,
      active: true,
    },
    {
      id: 2,
      title: "새로운 향기의 시작",
      subtitle: "DewScent 2025 컬렉션",
      link: "pages/products.php",
      imageUrl: "",
      order: 2,
      active: true,
    },
    {
      id: 3,
      title: "봄의 향기를 담다",
      subtitle: "벚꽃 에디션 출시",
      link: "pages/products.php",
      imageUrl: "",
      order: 3,
      active: true,
    },
    {
      id: 4,
      title: "특별한 선물",
      subtitle: "기프트 세트 20% 할인",
      link: "pages/products.php",
      imageUrl: "",
      order: 4,
      active: true,
    },
    {
      id: 5,
      title: "시그니처 향기",
      subtitle: "베스트셀러 모음",
      link: "pages/products.php",
      imageUrl: "",
      order: 5,
      active: true,
    },
  ];

  async function getBanners() {
    try {
      const now = Date.now();
      if (bannersCache && now - bannersCacheTime < BANNERS_CACHE_DURATION) {
        return bannersCache;
      }

      const response = await getJSON("/banners.php");
      // 에러 응답 체크
      if (response && response.ok === false) {
        console.warn("[getBanners] API 에러:", response.message);
        return [];
      }
      // 배열인지 확인
      const banners = Array.isArray(response) ? response : [];
      bannersCache = banners;
      bannersCacheTime = now;
      console.log("[getBanners] 배너 로드:", banners.length, "개");
      return bannersCache;
    } catch (e) {
      console.error("[getBanners] 배너 조회 오류:", e);
      return [];
    }
  }

  async function setBanners(banners) {
    try {
      // 개별 배너를 POST/PUT으로 저장
      for (const banner of banners) {
        if (banner.id) {
          await putJSON("/banners.php", banner);
        } else {
          await postJSON("/banners.php", banner);
        }
      }
      // 캐시 무효화 (저장 후 즉시 반영되도록)
      bannersCache = null;
      bannersCacheTime = 0;
      // 새로 저장한 배너로 캐시 업데이트
      bannersCache = banners;
      bannersCacheTime = Date.now();
      console.log(
        "[setBanners] 배너 저장 완료, 캐시 클리어:",
        banners.length,
        "개"
      );
    } catch (e) {
      console.error("[setBanners] 배너 저장 오류:", e);
      throw e;
    }
  }

  async function getActiveBanners() {
    try {
      const banners = await getBanners();
      if (!banners || !Array.isArray(banners)) {
        return [];
      }
      const activeBanners = banners.filter(
        (b) => b.active !== false && b.active !== 0
      );
      return activeBanners.sort((a, b) => (a.order || 0) - (b.order || 0));
    } catch (e) {
      console.error("활성 배너 조회 오류:", e);
      return [];
    }
  }

  function clearBannersCache() {
    bannersCache = null;
    bannersCacheTime = 0;
  }

  // ========== 팝업 관리 ==========
  let popupsCache = null;
  let popupsCacheTime = 0;
  const POPUPS_CACHE_DURATION = 60000; // 1분 캐시

  async function getPopups() {
    try {
      const now = Date.now();
      if (popupsCache && now - popupsCacheTime < POPUPS_CACHE_DURATION) {
        return popupsCache;
      }

      const popups = await getJSON("/popups.php");
      popupsCache = popups || [];
      popupsCacheTime = now;
      return popupsCache;
    } catch (e) {
      console.error("팝업 조회 오류:", e);
      return [];
    }
  }

  async function setPopups(popups) {
    try {
      // 개별 팝업을 POST/PUT으로 저장
      for (const popup of popups) {
        if (popup.id) {
          await putJSON("/popups.php", popup);
        } else {
          await postJSON("/popups.php", popup);
        }
      }
      // 캐시 무효화 (저장 후 즉시 반영되도록)
      popupsCache = null;
      popupsCacheTime = 0;
      // 새로 저장한 팝업으로 캐시 업데이트
      popupsCache = popups;
      popupsCacheTime = Date.now();
      console.log(
        "[setPopups] 팝업 저장 완료, 캐시 클리어:",
        popups.length,
        "개"
      );
    } catch (e) {
      console.error("팝업 저장 오류:", e);
      throw e;
    }
  }

  async function deletePopup(id) {
    try {
      await deleteJSON(`/popups.php?id=${id}`);
      // 캐시 무효화
      popupsCache = null;
      popupsCacheTime = 0;
      console.log("[deletePopup] 팝업 삭제 완료, ID:", id);
      return { ok: true };
    } catch (e) {
      console.error("팝업 삭제 오류:", e);
      throw e;
    }
  }

  async function getActivePopups() {
    try {
      const popups = await getPopups();
      if (!popups || !Array.isArray(popups)) {
        console.warn("[getActivePopups] popups가 배열이 아닙니다:", popups);
        return [];
      }
      const now = new Date().toISOString().split("T")[0];
      const activePopups = popups
        .filter((p) => {
          // active 필드 확인 (1, true, '1', 또는 숫자로 변환했을 때 1)
          const activeValue = p.active;
          if (
            activeValue !== 1 &&
            activeValue !== true &&
            activeValue !== "1" &&
            parseInt(activeValue) !== 1
          ) {
            console.log(
              "[getActivePopups] 비활성 팝업 필터링:",
              p.id,
              "active=",
              activeValue
            );
            return false;
          }
          // 시작일 확인
          if (p.startDate && p.startDate > now) {
            console.log(
              "[getActivePopups] 시작일 미래 팝업 필터링:",
              p.id,
              "startDate=",
              p.startDate,
              "now=",
              now
            );
            return false;
          }
          // 종료일 확인
          if (p.endDate && p.endDate < now) {
            console.log(
              "[getActivePopups] 종료일 과거 팝업 필터링:",
              p.id,
              "endDate=",
              p.endDate,
              "now=",
              now
            );
            return false;
          }
          return true;
        })
        .sort((a, b) => (a.order || 0) - (b.order || 0));

      console.log(
        "[getActivePopups] 활성 팝업:",
        activePopups.length,
        "개 / 전체:",
        popups.length,
        "개",
        activePopups
      );
      return activePopups;
    } catch (e) {
      console.error("활성 팝업 조회 오류:", e);
      return [];
    }
  }

  // ========== 메인 상품 배치 관리 ==========
  let mainProductsCache = null;
  let mainProductsCacheTime = 0;
  const MAIN_PRODUCTS_CACHE_DURATION = 60000; // 1분 캐시

  async function getMainProductIds() {
    try {
      const now = Date.now();
      if (
        mainProductsCache &&
        now - mainProductsCacheTime < MAIN_PRODUCTS_CACHE_DURATION
      ) {
        return mainProductsCache;
      }

      const ids = await getJSON("/main-products.php");
      // 배열이 아니거나 에러 응답인 경우 처리
      if (!Array.isArray(ids)) {
        if (ids && ids.ok === false) {
          console.warn("[getMainProductIds] API 에러:", ids.message);
          return [];
        }
        return [];
      }

      // 숫자 배열로 변환
      const numericIds = ids.map((id) => Number(id)).filter((id) => !isNaN(id));
      mainProductsCache = numericIds;
      mainProductsCacheTime = now;
      console.log("[getMainProductIds] 메인 상품 ID 로드:", numericIds);
      return mainProductsCache;
    } catch (e) {
      console.error("[getMainProductIds] 메인 상품 조회 오류:", e);
      return [];
    }
  }

  async function setMainProductIds(ids) {
    try {
      await putJSON("/main-products.php", { productIds: ids });
      mainProductsCache = ids;
      mainProductsCacheTime = Date.now();
    } catch (e) {
      console.error("메인 상품 저장 오류:", e);
      throw e;
    }
  }

  // ========== 쿠폰 관리 ==========
  let couponsCache = null;
  let couponsCacheTime = 0;
  const CACHE_DURATION = 60000; // 1분 캐시

  async function getCoupons() {
    try {
      const now = Date.now();
      if (couponsCache && now - couponsCacheTime < CACHE_DURATION) {
        return couponsCache;
      }

      const response = await fetch(`${BASE_URL}/coupons.php`);
      const data = await response.json();

      if (data.success && data.coupons) {
        // DB 필드명을 JavaScript 필드명으로 변환
        couponsCache = data.coupons.map((c) => ({
          id: c.id,
          code: c.code,
          name: c.name,
          type: c.type,
          value: c.value,
          minAmount: c.min_amount,
          maxDiscount: c.max_discount,
          startDate: c.start_date || "",
          endDate: c.end_date || "",
          active: c.active == 1,
          usageLimit: c.usage_limit,
          usedCount: c.used_count,
          createdAt: c.created_at ? c.created_at.split(" ")[0] : "",
        }));
        couponsCacheTime = now;
        return couponsCache;
      }
      return [];
    } catch (error) {
      console.error("쿠폰 목록 조회 실패:", error);
      return [];
    }
  }

  function setCoupons(coupons) {
    // DB에 저장되므로 더 이상 localStorage 사용 안 함
    // 캐시만 업데이트
    couponsCache = coupons;
    couponsCacheTime = Date.now();
  }

  function clearCouponsCache() {
    couponsCache = null;
    couponsCacheTime = 0;
  }

  async function getActiveCoupons() {
    const coupons = await getCoupons();
    const now = new Date().toISOString().split("T")[0];
    return coupons.filter((c) => {
      if (!c.active) return false;
      if (c.startDate && c.startDate > now) return false;
      if (c.endDate && c.endDate < now) return false;
      if (c.usageLimit > 0 && c.usedCount >= c.usageLimit) return false;
      return true;
    });
  }

  async function validateCoupon(code, amount) {
    try {
      const response = await fetch(`${BASE_URL}/coupons.php?action=validate`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "include",
        body: JSON.stringify({ code, amount }),
      });

      const data = await response.json();

      if (data.success && data.valid) {
        // DB 필드명 변환
        const coupon = data.coupon;
        return {
          valid: true,
          coupon: {
            id: coupon.id,
            code: coupon.code,
            name: coupon.name,
            type: coupon.type,
            value: coupon.value,
            minAmount: coupon.min_amount,
            maxDiscount: coupon.max_discount,
            startDate: coupon.start_date || "",
            endDate: coupon.end_date || "",
            active: coupon.active == 1,
            usageLimit: coupon.usage_limit,
            usedCount: coupon.used_count,
          },
        };
      }

      return {
        valid: false,
        message: data.message || "유효하지 않은 쿠폰입니다.",
      };
    } catch (error) {
      console.error("쿠폰 검증 실패:", error);
      return { valid: false, message: "쿠폰 검증 중 오류가 발생했습니다." };
    }
  }

  function applyCoupon(coupon, amount) {
    let discount = 0;
    if (coupon.type === "percent") {
      discount = Math.floor((amount * coupon.value) / 100);
      if (coupon.maxDiscount > 0 && discount > coupon.maxDiscount) {
        discount = coupon.maxDiscount;
      }
    } else {
      discount = coupon.value;
    }
    return Math.min(discount, amount); // 할인금액이 주문금액을 초과하지 않도록
  }

  // ========== 공지사항/이벤트 관리 ==========
  let noticesCache = null;
  let noticesCacheTime = 0;
  const NOTICES_CACHE_DURATION = 60000; // 1분 캐시

  async function getNotices() {
    try {
      const now = Date.now();
      if (noticesCache && now - noticesCacheTime < NOTICES_CACHE_DURATION) {
        return noticesCache;
      }

      const response = await getJSON("/notices.php");
      // 에러 응답 체크
      if (response && response.ok === false) {
        console.warn("[getNotices] API 에러:", response.message);
        return [];
      }
      // 배열인지 확인
      const notices = Array.isArray(response) ? response : [];
      noticesCache = notices;
      noticesCacheTime = now;
      console.log("[getNotices] 공지사항 로드:", notices.length, "개");
      return noticesCache;
    } catch (e) {
      console.error("공지사항 조회 오류:", e);
      return [];
    }
  }

  async function setNotices(notices) {
    try {
      // 개별 공지사항을 POST/PUT으로 저장
      for (const notice of notices) {
        if (notice.id) {
          await putJSON("/notices.php", notice);
        } else {
          await postJSON("/notices.php", notice);
        }
      }
      // 캐시 무효화 (저장 후 즉시 반영되도록)
      noticesCache = null;
      noticesCacheTime = 0;
      // 새로 저장한 공지사항으로 캐시 업데이트
      noticesCache = notices;
      noticesCacheTime = Date.now();
      console.log(
        "[setNotices] 공지사항 저장 완료, 캐시 클리어:",
        notices.length,
        "개"
      );
    } catch (e) {
      console.error("공지사항 저장 오류:", e);
      throw e;
    }
  }

  async function deleteNotice(id) {
    try {
      await deleteJSON(`/notices.php?id=${id}`);
      // 캐시 무효화
      noticesCache = null;
      noticesCacheTime = 0;
      console.log("[deleteNotice] 공지사항 삭제 완료, ID:", id);
      return { ok: true };
    } catch (e) {
      console.error("공지사항 삭제 오류:", e);
      throw e;
    }
  }

  async function getActiveNotices() {
    try {
      const notices = await getNotices();
      // 배열인지 확인
      if (!Array.isArray(notices)) {
        console.warn("[getActiveNotices] notices가 배열이 아닙니다:", notices);
        return [];
      }
      const now = new Date().toISOString().split("T")[0];
      const activeNotices = notices
        .filter((n) => {
          if (!n.active && n.active !== 0) return false;
          if (n.startDate && n.startDate > now) return false;
          if (n.endDate && n.endDate < now) return false;
          return true;
        })
        .sort((a, b) => {
          // 이벤트가 공지사항보다 먼저, 그 다음 날짜순
          if (a.type !== b.type) return a.type === "event" ? -1 : 1;
          return new Date(b.createdAt || 0) - new Date(a.createdAt || 0);
        });
      console.log(
        "[getActiveNotices] 활성 공지사항:",
        activeNotices.length,
        "개"
      );
      return activeNotices;
    } catch (e) {
      console.error("[getActiveNotices] 활성 공지사항 조회 오류:", e);
      return [];
    }
  }

  // ========== 사이트 설정 ==========
  let siteSettingsCache = null;
  let siteSettingsCacheTime = 0;
  const SITE_SETTINGS_CACHE_DURATION = 300000; // 5분 캐시

  async function getSiteSettings() {
    try {
      const now = Date.now();
      if (
        siteSettingsCache &&
        now - siteSettingsCacheTime < SITE_SETTINGS_CACHE_DURATION
      ) {
        return siteSettingsCache;
      }

      const settings = await getJSON("/settings.php");
      siteSettingsCache = settings || {};
      siteSettingsCacheTime = now;
      return siteSettingsCache;
    } catch (e) {
      console.error("사이트 설정 조회 오류:", e);
      return {};
    }
  }

  async function setSiteSettings(settings) {
    try {
      await putJSON("/settings.php", settings);
      siteSettingsCache = settings;
      siteSettingsCacheTime = Date.now();
    } catch (e) {
      console.error("사이트 설정 저장 오류:", e);
      throw e;
    }
  }

  // ========== 감정 섹션 관리 ==========
  let emotionsCache = null;
  let emotionsCacheTime = 0;
  const EMOTIONS_CACHE_DURATION = 60000; // 1분 캐시

  async function getEmotions() {
    try {
      const now = Date.now();
      // 캐시된 값이 있고 유효한지 확인 (배열인지도 확인)
      if (
        emotionsCache &&
        Array.isArray(emotionsCache) &&
        now - emotionsCacheTime < EMOTIONS_CACHE_DURATION
      ) {
        return emotionsCache;
      }

      const response = await getJSON("/emotions.php");
      // 에러 응답 체크
      if (response && response.ok === false) {
        console.warn("[getEmotions] API 에러:", response.message);
        emotionsCache = [];
        emotionsCacheTime = now;
        return [];
      }
      // 배열인지 확인
      const emotions = Array.isArray(response) ? response : [];
      // 캐시에 저장 (배열인 경우만)
      if (Array.isArray(emotions)) {
        emotionsCache = emotions;
        emotionsCacheTime = now;
        console.log("[getEmotions] 감정 로드:", emotions.length, "개");
      } else {
        // 배열이 아니면 빈 배열로 캐시
        emotionsCache = [];
        emotionsCacheTime = now;
        console.warn("[getEmotions] 응답이 배열이 아닙니다:", response);
      }
      return emotionsCache;
    } catch (e) {
      console.error("[getEmotions] 감정 조회 오류:", e);
      // 오류 발생 시 캐시도 초기화
      emotionsCache = [];
      emotionsCacheTime = 0;
      return [];
    }
  }

  async function setEmotions(emotions) {
    try {
      await postJSON("/emotions.php", emotions);
      // 캐시 무효화 (저장 후 즉시 반영되도록)
      emotionsCache = null;
      emotionsCacheTime = 0;
      // 새로 저장한 감정으로 캐시 업데이트
      emotionsCache = emotions;
      emotionsCacheTime = Date.now();
      console.log(
        "[setEmotions] 감정 저장 완료, 캐시 클리어:",
        emotions.length,
        "개"
      );
    } catch (e) {
      console.error("[setEmotions] 감정 저장 오류:", e);
      throw e;
    }
  }

  async function getActiveEmotions() {
    try {
      const emotions = await getEmotions();
      // 배열인지 확인 (이중 체크로 안전성 강화)
      if (!emotions || !Array.isArray(emotions)) {
        console.warn(
          "[getActiveEmotions] emotions가 배열이 아닙니다:",
          emotions
        );
        return [];
      }
      // 빈 배열 체크
      if (emotions.length === 0) {
        return [];
      }
      // filter와 sort 안전하게 실행
      const activeEmotions = emotions
        .filter((e) => e && e.active && e.active !== 0)
        .sort((a, b) => (a.order || 0) - (b.order || 0));
      console.log(
        "[getActiveEmotions] 활성 감정:",
        activeEmotions.length,
        "개"
      );
      return activeEmotions;
    } catch (e) {
      console.error("[getActiveEmotions] 활성 감정 조회 오류:", e);
      return [];
    }
  }

  // ========== 섹션 타이틀 관리 ==========
  let sectionsCache = null;
  let sectionsCacheTime = 0;
  const SECTIONS_CACHE_DURATION = 300000; // 5분 캐시

  async function getSections() {
    try {
      const now = Date.now();
      if (sectionsCache && now - sectionsCacheTime < SECTIONS_CACHE_DURATION) {
        return sectionsCache;
      }

      const response = await getJSON("/sections.php");
      // 에러 응답 체크
      if (response && response.ok === false) {
        console.warn("[getSections] API 에러:", response.message);
        return {};
      }
      // 객체인지 확인
      const sections =
        response && typeof response === "object" && !Array.isArray(response)
          ? response
          : {};
      sectionsCache = sections;
      sectionsCacheTime = now;
      console.log(
        "[getSections] 섹션 설정 로드:",
        Object.keys(sections).length,
        "개"
      );
      return sectionsCache;
    } catch (e) {
      console.error("[getSections] 섹션 조회 오류:", e);
      return {};
    }
  }

  async function setSections(sections) {
    try {
      await putJSON("/sections.php", sections);
      // 캐시 무효화 (저장 후 즉시 반영되도록)
      sectionsCache = null;
      sectionsCacheTime = 0;
      // 새로 저장한 섹션으로 캐시 업데이트
      sectionsCache = sections;
      sectionsCacheTime = Date.now();
      console.log("[setSections] 섹션 저장 완료, 캐시 클리어");
    } catch (e) {
      console.error("[setSections] 섹션 저장 오류:", e);
      throw e;
    }
  }

  // ========== 감정별 추천 상품 관리 ==========
  const EMOTION_RECOMMENDATIONS_KEY = "dewscent_emotion_recommendations";
  const WEEKLY_RECOMMENDATIONS_KEY = "dewscent_weekly_recommendations";

  // 7일 주기 랜덤 추천 시드 생성
  function getWeeklySeed() {
    const daysSinceEpoch = Math.floor(Date.now() / (1000 * 60 * 60 * 24));
    const weekNumber = Math.floor(daysSinceEpoch / 7);
    return weekNumber;
  }

  // 7일 주기 랜덤 추천 가져오기/저장
  function getWeeklyRecommendations() {
    try {
      const stored = localStorage.getItem(WEEKLY_RECOMMENDATIONS_KEY);
      if (stored) {
        const data = JSON.parse(stored);
        // 주간 시드가 동일하면 캐시된 데이터 사용
        if (data.weekSeed === getWeeklySeed()) {
          return data.recommendations;
        }
      }
    } catch (e) {
      console.error("Error reading weekly recommendations:", e);
    }
    return null;
  }

  function setWeeklyRecommendations(emotionKey, productIds) {
    try {
      const stored = localStorage.getItem(WEEKLY_RECOMMENDATIONS_KEY);
      let data = stored
        ? JSON.parse(stored)
        : { weekSeed: getWeeklySeed(), recommendations: {} };

      // 주간 시드가 다르면 리셋
      if (data.weekSeed !== getWeeklySeed()) {
        data = { weekSeed: getWeeklySeed(), recommendations: {} };
      }

      data.recommendations[emotionKey] = productIds;
      localStorage.setItem(WEEKLY_RECOMMENDATIONS_KEY, JSON.stringify(data));
    } catch (e) {
      console.error("Error saving weekly recommendations:", e);
    }
  }

  // 감정별 추천 상품 가져오기 (캐싱 추가)
  // limit: 메인 팝업에서는 4개, 전체보기에서는 10개
  let emotionRecommendationsCache = {};
  let emotionRecommendationsCacheTime = {};
  const EMOTION_RECOMMENDATIONS_CACHE_DURATION = 300000; // 5분 캐시 (7일 주기이므로)

  async function getEmotionRecommendations(
    emotionKey,
    limit = 4,
    onUpdate = null
  ) {
    // 캐싱 확인
    const now = Date.now();
    const cacheKey = `${emotionKey}_${limit}`;
    if (
      emotionRecommendationsCache[cacheKey] &&
      emotionRecommendationsCacheTime[cacheKey] &&
      now - emotionRecommendationsCacheTime[cacheKey] <
        EMOTION_RECOMMENDATIONS_CACHE_DURATION
    ) {
      console.log(
        `[getEmotionRecommendations] 캐시된 추천 상품 사용 (${emotionKey})`
      );
      return emotionRecommendationsCache[cacheKey];
    }

    // 1) 즉시 반환: window.products 기반 필터 추천
    let immediateProducts = [];
    if (
      typeof window !== "undefined" &&
      window.products &&
      Array.isArray(window.products) &&
      window.products.length > 0
    ) {
      // window.products를 사용하여 즉시 필터링
      immediateProducts = window.products
        .filter((p) => {
          // emotionKeys 확인
          let emotionKeys = [];
          if (p.emotionKeys && Array.isArray(p.emotionKeys)) {
            emotionKeys = p.emotionKeys;
          } else if (p.emotion_keys) {
            try {
              emotionKeys =
                typeof p.emotion_keys === "string"
                  ? JSON.parse(p.emotion_keys)
                  : p.emotion_keys;
              if (!Array.isArray(emotionKeys)) emotionKeys = [];
            } catch (e) {
              emotionKeys = [];
            }
          }

          // 해당 감정이 포함되어 있고 판매중인 상품만
          return (
            emotionKeys.includes(emotionKey) &&
            (p.status === "판매중" || !p.status)
          );
        })
        .slice(0, limit);

      // 7일 주기 랜덤 적용 (즉시 반환용)
      if (immediateProducts.length > 0) {
        const weeklySeed = getWeeklySeed();
        const emotionSeed = emotionKey
          .split("")
          .reduce((acc, c) => acc + c.charCodeAt(0), 0);
        const combinedSeed = weeklySeed * 1000 + emotionSeed;

        const shuffled = [...immediateProducts].sort((a, b) => {
          const hashA = (a.id * combinedSeed) % 10000;
          const hashB = (b.id * combinedSeed) % 10000;
          return hashA - hashB;
        });

        immediateProducts = shuffled.slice(0, limit);
      }
    }

    // 즉시 반환할 결과 (window.products 기반)
    let immediateResult = immediateProducts.length > 0 ? immediateProducts : [];

    // 2) 백그라운드에서 서버 추천 조회 (비동기)
    (async () => {
      try {
        // 실제 DB에서 상품 목록 가져오기 (캐시 사용)
        let allProducts = [];
        try {
          allProducts = await getPublicProducts();
          // DB에서 가져온 상품을 localStorage 형식에 맞게 변환
          allProducts = allProducts
            .map((p) => {
              // emotion_keys를 배열로 변환
              let emotionKeys = [];
              if (p.emotion_keys) {
                try {
                  emotionKeys =
                    typeof p.emotion_keys === "string"
                      ? JSON.parse(p.emotion_keys)
                      : p.emotion_keys;
                  if (!Array.isArray(emotionKeys)) emotionKeys = [];
                } catch (e) {
                  emotionKeys = [];
                }
              } else if (p.emotionKeys) {
                emotionKeys = Array.isArray(p.emotionKeys)
                  ? p.emotionKeys
                  : [p.emotionKeys];
              }

              // 이미지 URL 정리 (null, 빈 문자열, 'null' 문자열 제외)
              let imageUrl = "";
              const rawImage = p.image || p.imageUrl || "";
              if (
                rawImage &&
                rawImage !== null &&
                rawImage !== "" &&
                rawImage !== "null" &&
                rawImage !== "NULL" &&
                typeof rawImage === "string" &&
                rawImage.trim().length > 10
              ) {
                imageUrl = rawImage.trim();
              }

              let detailImageUrl = "";
              const rawDetailImage = p.detail_image || p.detailImageUrl || "";
              if (
                rawDetailImage &&
                rawDetailImage !== null &&
                rawDetailImage !== "" &&
                rawDetailImage !== "null" &&
                rawDetailImage !== "NULL" &&
                typeof rawDetailImage === "string" &&
                rawDetailImage.trim().length > 10
              ) {
                detailImageUrl = rawDetailImage.trim();
              }

              return {
                ...p,
                category: p.type || p.category || "향수",
                imageUrl: imageUrl,
                detailImageUrl: detailImageUrl,
                fragranceType: p.fragrance_type || p.fragranceType || null,
                emotionKeys: emotionKeys,
              };
            })
            .filter((p) => p.status === "판매중");
        } catch (e) {
          console.error("상품 목록 로드 실패:", e);
          // 실패하면 localStorage에서 가져오기
          allProducts = getStoredProducts().filter(
            (p) => p.status === "판매중"
          );
        }

        if (allProducts.length === 0) {
          return;
        }

        // 관리자가 설정한 추천 상품이 있으면 사용 (DB에서 가져오기)
        try {
          const recommendations = await getJSON(
            `/emotion-recommendations.php?emotion_key=${emotionKey}`
          );
          if (Array.isArray(recommendations) && recommendations.length > 0) {
            // product_id 목록 추출
            const productIds = recommendations
              .sort((a, b) => (a.order || 0) - (b.order || 0))
              .map((item) => item.productId);

            const uniqueIds = [...new Set(productIds)];
            const recommendedProducts = uniqueIds
              .map((id) =>
                allProducts.find((p) => p.id === id || p.id === parseInt(id))
              )
              .filter((p) => p && p.status === "판매중")
              .filter(
                (p, index, self) =>
                  index === self.findIndex((prod) => prod.id === p.id)
              );

            if (recommendedProducts.length > 0) {
              // 관리자에서 선택한 순서대로 반환 (limit 적용)
              const result = recommendedProducts.slice(0, limit);
              // 캐시 저장
              emotionRecommendationsCache[cacheKey] = result;
              emotionRecommendationsCacheTime[cacheKey] = Date.now();

              // 콜백으로 업데이트 (있으면)
              if (typeof onUpdate === "function") {
                onUpdate(result);
              }

              return;
            }
          }
        } catch (e) {
          console.error("Error getting recommendations from DB:", e);
        }
      } catch (e) {
        console.error("[getEmotionRecommendations] 백그라운드 조회 오류:", e);
      }
    })();

    // 즉시 반환 (window.products 기반)
    if (immediateResult.length > 0) {
      // 캐시 저장 (임시)
      emotionRecommendationsCache[cacheKey] = immediateResult;
      emotionRecommendationsCacheTime[cacheKey] = now;
      return immediateResult;
    }

    // window.products가 없거나 결과가 없으면 빈 배열 반환 (백그라운드에서 처리됨)
    const emptyResult = [];
    emotionRecommendationsCache[cacheKey] = emptyResult;
    emotionRecommendationsCacheTime[cacheKey] = now;
    return emptyResult;
  }

  // 완전 랜덤으로 상품 선택 (중복 제거, 매번 다른 결과)
  function getRandomProducts(products, emotionKey, count = 4) {
    // 중복 제거: id 기준으로 고유한 상품만 유지
    const uniqueProducts = products.filter(
      (p, index, self) => index === self.findIndex((prod) => prod.id === p.id)
    );

    if (uniqueProducts.length <= count) return uniqueProducts;

    // Fisher-Yates 셔플 알고리즘 (완전 랜덤)
    const shuffled = [...uniqueProducts];
    for (let i = shuffled.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]];
    }

    // 중복 없이 count개 반환
    const result = [];
    const seenIds = new Set();
    for (const product of shuffled) {
      if (!seenIds.has(product.id)) {
        result.push(product);
        seenIds.add(product.id);
        if (result.length >= count) break;
      }
    }

    return result;
  }

  // 7일 주기로 상품 순환 (중복 제거) - 이전 버전 호환용
  function getWeeklyRotatedProducts(products, emotionKey) {
    // 중복 제거: id 기준으로 고유한 상품만 유지
    const uniqueProducts = products.filter(
      (p, index, self) => index === self.findIndex((prod) => prod.id === p.id)
    );

    if (uniqueProducts.length <= 4) return uniqueProducts.slice(0, 4);

    const daysSinceEpoch = Math.floor(Date.now() / (1000 * 60 * 60 * 24));
    const weekCycle = Math.floor(daysSinceEpoch / 7);
    const seed = weekCycle + emotionKey.charCodeAt(0);

    // 시드 기반 셔플
    const shuffled = [...uniqueProducts].sort((a, b) => {
      const hashA = (a.id * seed) % 1000;
      const hashB = (b.id * seed) % 1000;
      return hashA - hashB;
    });

    // 중복 없이 4개 반환
    const result = [];
    const seenIds = new Set();
    for (const product of shuffled) {
      if (!seenIds.has(product.id)) {
        result.push(product);
        seenIds.add(product.id);
        if (result.length >= 4) break;
      }
    }

    return result;
  }

  // DB 상품 기반 자동 추천 (매번 랜덤)
  function getAutoEmotionRecommendationsFromDB(allProducts, emotionKey) {
    // 중복 제거: id 기준으로 고유한 상품만 유지
    const uniqueProducts = allProducts.filter(
      (p, index, self) => index === self.findIndex((prod) => prod.id === p.id)
    );

    // 감정별 카테고리 매핑
    const emotionCategoryMap = {
      calm: ["향수", "디퓨저"],
      warm: ["향수", "바디미스트"],
      fresh: ["바디미스트", "섬유유연제", "헤어미스트"],
      romantic: ["향수", "바디미스트"],
      focus: ["향수", "디퓨저"],
      refresh: ["바디미스트", "섬유유연제", "룸스프레이"],
    };

    const categories = emotionCategoryMap[emotionKey] || ["향수"];
    let filtered = uniqueProducts.filter(
      (p) => categories.includes(p.category) || categories.includes(p.type)
    );

    // 카테고리 매칭이 안 되면 전체 상품에서 랜덤
    if (filtered.length === 0) {
      filtered = uniqueProducts;
    }

    return getRandomProducts(filtered, emotionKey, 4);
  }

  // 자동 추천 (관리자 설정이 없을 때) - 이전 버전 호환용
  function getAutoEmotionRecommendations(emotionKey) {
    const allProducts = getStoredProducts().filter(
      (p) => p.status === "판매중"
    );

    // 중복 제거: id 기준으로 고유한 상품만 유지
    const uniqueProducts = allProducts.filter(
      (p, index, self) => index === self.findIndex((prod) => prod.id === p.id)
    );

    // 감정별 카테고리 매핑
    const emotionCategoryMap = {
      calm: ["향수", "디퓨저"],
      warm: ["향수", "바디미스트"],
      fresh: ["바디미스트", "섬유유연제"],
      romantic: ["향수", "바디미스트"],
      focus: ["향수", "디퓨저"],
      refresh: ["바디미스트", "섬유유연제"],
    };

    const categories = emotionCategoryMap[emotionKey] || ["향수"];
    let filtered = uniqueProducts.filter((p) =>
      categories.includes(p.category)
    );

    if (filtered.length === 0) {
      filtered = uniqueProducts; // 카테고리 매칭 실패 시 전체 상품
    }

    return getRandomProducts(filtered, emotionKey, 4);
  }

  // 감정별 추천 상품 설정 (관리자용)
  async function setEmotionRecommendations(emotionKey, productIds) {
    try {
      // 중복 제거: Set을 사용하여 고유한 ID만 저장
      const uniqueIds = [...new Set(productIds)];
      await postJSON("/emotion-recommendations.php", {
        emotionKey: emotionKey,
        productIds: uniqueIds,
      });
    } catch (e) {
      console.error("Error setting recommendations:", e);
      throw e;
    }
  }

  // 모든 감정별 추천 상품 가져오기 (관리자용)
  async function getAllEmotionRecommendations() {
    try {
      const recommendations = await getJSON("/emotion-recommendations.php");
      // DB 형식을 JavaScript 형식으로 변환
      const result = {};
      if (Array.isArray(recommendations)) {
        recommendations.forEach((item) => {
          if (!result[item.emotionKey]) {
            result[item.emotionKey] = { productIds: [], updatedAt: null };
          }
          result[item.emotionKey].productIds.push(item.productId);
        });
      }
      return result;
    } catch (e) {
      console.error("Error getting recommendations:", e);
      return {};
    }
  }

  w.API = {
    getProfile,
    getOrders,
    getUsers,
    getAdminOrders,
    createOrder,
    updateOrderStatus,
    requestOrderCancel,
    confirmPayment,
    approveCancel,
    rejectCancel,
    // 문의 관련
    getInquiries,
    createInquiry,
    updateInquiryAnswer,
    // 리뷰 관련
    getReviews,
    createReview,
    deleteReview,
    // 상품 관련
    getProducts,
    getProduct,
    createProduct,
    updateProduct,
    deleteProduct,
    getPublicProducts,
    // 배너/캐러셀
    getBanners,
    setBanners,
    getActiveBanners,
    // 팝업
    getPopups,
    setPopups,
    deletePopup,
    getActivePopups,
    // 메인 상품 배치
    getMainProductIds,
    setMainProductIds,
    // 사이트 설정
    getSiteSettings,
    setSiteSettings,
    // 감정 섹션
    getEmotions,
    setEmotions,
    getActiveEmotions,
    // 섹션 타이틀
    getSections,
    setSections,
    // 감정별 추천 상품
    getEmotionRecommendations,
    setEmotionRecommendations,
    getAllEmotionRecommendations,
    // 쿠폰
    getCoupons,
    setCoupons,
    clearCouponsCache,
    getActiveCoupons,
    validateCoupon,
    applyCoupon,
    // 공지사항/이벤트
    getNotices,
    setNotices,
    deleteNotice,
    getActiveNotices,
    // 배송 추적 시뮬레이션
    simulateShipping: function (orderId) {
      const ORDER_DETAILS_KEY = "dewscent_order_details";
      let orderDetails = {};
      try {
        const stored = localStorage.getItem(ORDER_DETAILS_KEY);
        if (stored) orderDetails = JSON.parse(stored);
      } catch {}

      const order = orderDetails[orderId];
      if (!order || !order.tracking) return order;

      const now = new Date();
      const today = now.toISOString().split("T")[0];
      const time = `${String(now.getHours()).padStart(2, "0")}:${String(
        now.getMinutes()
      ).padStart(2, "0")}`;

      // 주문일로부터 경과 시간 계산 (시뮬레이션)
      const orderDate = new Date(order.orderedAt);
      const daysDiff = Math.floor((now - orderDate) / (1000 * 60 * 60 * 24));

      // 배송 상태 업데이트 (시뮬레이션)
      if (order.status === "결제대기") {
        // 결제 완료 시뮬레이션 (1일 후)
        if (daysDiff >= 1) {
          order.status = "결제완료";
          order.tracking.history.push({
            status: "결제완료",
            date: today,
            time: time,
            message: "결제가 완료되었습니다.",
          });
        }
      } else if (order.status === "결제완료") {
        // 배송 준비 시뮬레이션 (2일 후)
        if (daysDiff >= 2) {
          order.status = "배송준비중";
          order.tracking.history.push({
            status: "배송준비중",
            date: today,
            time: time,
            message: "상품을 포장하고 있습니다.",
          });
        }
      } else if (order.status === "배송준비중") {
        // 배송 시작 시뮬레이션 (3일 후)
        if (daysDiff >= 3 && !order.tracking.number) {
          order.status = "배송중";
          // 운송장 번호 생성 (시뮬레이션)
          order.tracking.number = `1234567890${String(order.id).slice(-4)}`;
          order.tracking.history.push({
            status: "배송중",
            date: today,
            time: time,
            message: "배송이 시작되었습니다.",
          });
        }
      } else if (order.status === "배송중") {
        // 배송 완료 시뮬레이션 (5일 후)
        if (daysDiff >= 5) {
          order.status = "배송완료";
          order.tracking.history.push({
            status: "배송완료",
            date: today,
            time: time,
            message: "배송이 완료되었습니다.",
          });
        } else if (daysDiff >= 4) {
          // 배송 중간 업데이트
          const lastUpdate =
            order.tracking.history[order.tracking.history.length - 1];
          if (
            lastUpdate &&
            lastUpdate.status === "배송중" &&
            lastUpdate.date !== today
          ) {
            order.tracking.history.push({
              status: "배송중",
              date: today,
              time: time,
              message: "배송 중입니다.",
            });
          }
        }
      }

      // 주문 상세 정보 업데이트
      orderDetails[orderId] = order;
      localStorage.setItem(ORDER_DETAILS_KEY, JSON.stringify(orderDetails));

      // 주문 목록도 업데이트
      const ORDER_ADDS_KEY = "dewscent_order_adds";
      let adds = [];
      try {
        const stored = localStorage.getItem(ORDER_ADDS_KEY);
        if (stored) adds = JSON.parse(stored);
      } catch {}

      const orderInList = adds.find((o) => o.id === orderId);
      if (orderInList) {
        orderInList.status = order.status;
        localStorage.setItem(ORDER_ADDS_KEY, JSON.stringify(adds));
      }

      return order;
    },
    // 유틸
    __MOCK__: mock,
    __getStoredProducts: getStoredProducts,
    __setStoredProducts: setStoredProducts,
    // HTTP 메서드 (관리자 페이지용)
    getJSON,
    postJSON,
    putJSON,
    // 장바구니 API
    getCart: async function () {
      try {
        const res = await fetch(`${BASE_URL}/cart.php`, {
          method: "GET",
          credentials: "include",
        });
        const data = await res.json();
        if (!data.ok)
          throw new Error(data.message || "장바구니를 불러올 수 없습니다.");
        return data.items || [];
      } catch (e) {
        console.error("[API] getCart 오류:", e);
        return [];
      }
    },
    addToCart: async function (productId, variantId = null, quantity = 1) {
      try {
        const res = await fetch(`${BASE_URL}/cart.php`, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          credentials: "include",
          body: JSON.stringify({
            product_id: productId,
            variant_id: variantId,
            quantity: quantity,
          }),
        });
        const data = await res.json();
        if (!data.ok)
          throw new Error(data.message || "장바구니에 추가할 수 없습니다.");
        return data;
      } catch (e) {
        console.error("[API] addToCart 오류:", e);
        throw e;
      }
    },
    updateCartItem: async function (cartItemId, quantity) {
      try {
        const res = await fetch(`${BASE_URL}/cart.php`, {
          method: "PUT",
          headers: { "Content-Type": "application/json" },
          credentials: "include",
          body: JSON.stringify({
            id: cartItemId,
            quantity: quantity,
          }),
        });
        const data = await res.json();
        if (!data.ok)
          throw new Error(data.message || "장바구니를 업데이트할 수 없습니다.");
        return data;
      } catch (e) {
        console.error("[API] updateCartItem 오류:", e);
        throw e;
      }
    },
    removeFromCart: async function (cartItemId) {
      try {
        const res = await fetch(`${BASE_URL}/cart.php`, {
          method: "DELETE",
          headers: { "Content-Type": "application/json" },
          credentials: "include",
          body: JSON.stringify({
            id: cartItemId,
          }),
        });
        const data = await res.json();
        if (!data.ok)
          throw new Error(data.message || "장바구니에서 삭제할 수 없습니다.");
        return data;
      } catch (e) {
        console.error("[API] removeFromCart 오류:", e);
        throw e;
      }
    },
  };
})(window);
