# 소셜 로그인 배포 주소 등록 가이드

닷홈에 배포 후 카카오톡과 네이버 소셜 로그인이 작동하려면 각 플랫폼의 개발자 콘솔에서 배포 주소(Redirect URI)를 등록해야 합니다.

## 1. 카카오 로그인 설정

### 1-1. 카카오 개발자 콘솔 접속
1. https://developers.kakao.com/ 접속
2. 로그인 후 "내 애플리케이션" 선택
3. 기존 앱 선택 (또는 새 앱 생성)

### 1-2. Redirect URI 등록
1. 왼쪽 메뉴에서 **"카카오 로그인"** 선택
2. **"Redirect URI"** 섹션에서 "Redirect URI 등록" 클릭
3. 배포 주소 입력:
   ```
   https://your-domain.dothome.co.kr/api/kakao_callback.php
   ```
   (your-domain을 실제 도메인으로 변경)

### 1-3. .env 파일 업데이트
닷홈 서버의 `.env` 파일에서 다음 항목 확인/수정:
```env
KAKAO_CLIENT_ID=your_kakao_client_id
KAKAO_REDIRECT_URI=https://your-domain.dothome.co.kr/api/kakao_callback.php
```

### 1-4. 활성화 설정
- 카카오 로그인 > 활성화 설정 > "카카오 로그인 활성화" ON
- 동의 항목 설정에서 필수 동의 항목 확인:
  - 닉네임 (필수)
  - 이메일 (필수)

---

## 2. 네이버 로그인 설정

### 2-1. 네이버 개발자 센터 접속
1. https://developers.naver.com/apps/ 접속
2. 로그인 후 기존 애플리케이션 선택 (또는 새로 등록)

### 2-2. 서비스 URL 및 Callback URL 등록
1. "API 설정" 탭 선택
2. **"서비스 URL"** 입력:
   ```
   https://your-domain.dothome.co.kr
   ```

3. **"Callback URL"** 입력:
   ```
   https://your-domain.dothome.co.kr/api/naver_callback.php
   ```
   (your-domain을 실제 도메인으로 변경)

### 2-3. .env 파일 업데이트
닷홈 서버의 `.env` 파일에서 다음 항목 확인/수정:
```env
NAVER_CLIENT_ID=your_naver_client_id
NAVER_CLIENT_SECRET=your_naver_client_secret
NAVER_REDIRECT_URI=https://your-domain.dothome.co.kr/api/naver_callback.php
```

### 2-4. 제공 정보 선택
- 회원이름 (필수)
- 이메일 주소 (필수)

---

## 3. 배포 체크리스트

배포 후 아래 항목들을 확인하세요:

### ✅ 파일 업로드 확인
- [ ] `.env` 파일이 서버에 업로드되었고 올바른 값이 설정됨
- [ ] `api/kakao_callback.php` 파일 존재
- [ ] `api/naver_callback.php` 파일 존재
- [ ] `config/env.php` 파일이 `.env`를 제대로 로드함

### ✅ 카카오 로그인
- [ ] Redirect URI가 카카오 개발자 콘솔에 등록됨
- [ ] 카카오 로그인이 활성화 상태임
- [ ] `.env`의 `KAKAO_CLIENT_ID`와 `KAKAO_REDIRECT_URI`가 올바름

### ✅ 네이버 로그인
- [ ] Callback URL이 네이버 개발자 센터에 등록됨
- [ ] 서비스 URL이 올바르게 설정됨
- [ ] `.env`의 `NAVER_CLIENT_ID`, `NAVER_CLIENT_SECRET`, `NAVER_REDIRECT_URI`가 올바름

### ✅ 테스트
1. 메인 페이지에서 로그인 버튼 클릭
2. 카카오 로그인 버튼 클릭 → 카카오 로그인 페이지로 이동하는지 확인
3. 네이버 로그인 버튼 클릭 → 네이버 로그인 페이지로 이동하는지 확인
4. 실제로 로그인하여 회원 정보가 저장되는지 확인

---

## 4. 트러블슈팅

### 문제: "redirect_uri 파라미터가 등록되지 않았습니다" 에러 (카카오)
**원인**: Redirect URI가 카카오 개발자 콘솔에 등록되지 않았거나 정확하지 않음
**해결**: 카카오 개발자 콘솔 > 카카오 로그인 > Redirect URI에 정확한 주소 등록

### 문제: "callback url is invalid" 에러 (네이버)
**원인**: Callback URL이 네이버 개발자 센터에 등록되지 않았거나 정확하지 않음
**해결**: 네이버 개발자 센터 > API 설정 > Callback URL에 정확한 주소 등록

### 문제: "Client ID가 잘못되었습니다" 에러
**원인**: `.env` 파일의 CLIENT_ID가 올바르지 않음
**해결**:
1. 카카오/네이버 개발자 콘솔에서 정확한 Client ID 확인
2. `.env` 파일의 `KAKAO_CLIENT_ID` 또는 `NAVER_CLIENT_ID` 수정
3. 서버에 `.env` 파일 재업로드 (파일질라 사용)

### 문제: .env 파일이 로드되지 않음
**원인**: 파일 권한 또는 경로 문제
**해결**:
1. `.env` 파일이 프로젝트 루트 디렉토리에 있는지 확인
2. 파일 권限을 644로 설정: `chmod 644 .env`
3. `config/env.php`에서 경로가 올바른지 확인

---

## 5. 보안 주의사항

⚠️ **중요**: 다음 사항을 반드시 지켜주세요!

1. **`.env` 파일을 GitHub에 업로드하지 마세요**
   - `.gitignore`에 `.env`가 포함되어 있는지 확인
   - 실수로 업로드된 경우 즉시 삭제하고 Client Secret 재발급

2. **Client Secret은 절대 공개하지 마세요**
   - 프론트엔드 JavaScript에 노출되지 않도록 주의
   - 서버 측 PHP 코드에서만 사용

3. **HTTPS 사용 권장**
   - 닷홈에서 SSL 인증서를 설정하여 HTTPS 사용
   - 카카오/네이버는 HTTPS를 권장하며, 일부 기능은 HTTPS 필수

---

## 6. 참고 자료

- [카카오 로그인 가이드](https://developers.kakao.com/docs/latest/ko/kakaologin/rest-api)
- [네이버 로그인 가이드](https://developers.naver.com/docs/login/api/api.md)
- [닷홈 호스팅 가이드](https://www.dothome.co.kr/)
