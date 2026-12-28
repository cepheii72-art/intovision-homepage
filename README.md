# 인트로비전(INTROVISION) 2026 홈페이지 & 포트폴리오 관리자

`introvision 회사소개서 NEW ok.pdf`와 `okgocorp.com`의 미니멀 에디토리얼 레이아웃을 참고해 제작한 정적 홈페이지와, 관리자가 직접 포트폴리오와 사이트 설정을 수정할 수 있는 **Python(Flask) 로컬 웹 관리자**입니다.

---

## 폴더 구조

```text
home2026/
├── index.html              # 메인 정적 홈페이지 (HTML5)
├── css/
│   └── style.css           # 플랫 에디토리얼 + 게슈탈트 디자인 시스템
├── js/
│   └── app.js              # JSON 동적 렌더링, 모달, 정적 문의 폼, GSAP
├── data/
│   ├── config.json         # 회사 정보, 연락처, Formspree URL, 카테고리, 클라이언트 목록
│   └── portfolio.json      # 포트폴리오 데이터 (관리자 도구에서 자동 갱신)
├── assets/
│   └── images/             # 회사소개서 PDF에서 추출·최적화한 이미지 및 업로드 이미지
├── admin/
│   ├── app.py              # Python Flask 관리자 서버 (정적 미리보기 + CRUD API)
│   ├── admin_config.json   # 관리자 포트, 자동 리사이즈 폭/품질 설정
│   ├── requirements.txt    # 최소 의존성 (flask, pillow)
│   ├── build_exe.bat       # PyInstaller 단일 .exe 빌드 스크립트
│   └── templates/
│       └── admin.html      # 관리자 웹 대시보드 UI
├── run_admin.bat           # 관리자 간편 실행 스크립트
└── README.md
```

---

## 1. 관리자 도구 실행 (포트폴리오 추가·수정·삭제)

`run_admin.bat`을 더블클릭하거나 터미널에서 아래 명령을 실행합니다.

```powershell
python admin/app.py
```

실행하면 브라우저가 자동으로 열립니다.
- **PC 관리자 대시보드**: `http://127.0.0.1:5050/admin`
- **PC 홈페이지 실시간 미리보기**: `http://127.0.0.1:5050/`
- **스마트폰(같은 Wi-Fi) 미리보기**: `admin_config.json`의 `host`가 `0.0.0.0`으로 설정되어 있으므로, 실행 시 콘솔에 표시되는 `http://<PC-IP>:5050/` (또는 `/admin`) 주소로 스마트폰 브라우저에서 바로 접속할 수 있습니다. (접속이 안 될 경우 Windows 방화벽에서 포트 `5050` 허용 필요)

### 주요 기능
- 포트폴리오 **추가 / 수정 / 삭제 / 순서 변경(↑↓)**
- 대표 이미지 및 갤러리 이미지 **업로드** (Pillow로 최대 1600px 자동 리사이즈·JPEG 최적화)
- `data/config.json` 기반 **전화번호, 이메일, Formspree URL, 파트너 목록** 관리
- 모든 변경 사항은 `data/portfolio.json` 및 `data/config.json`에 즉시 원자적으로 저장됩니다.

---

## 2. 정적 웹 호스팅 및 문의 폼 연결

이 프로젝트는 백엔드 없이도 동작하는 **정적 웹 전용** 구조입니다. `index.html`, `css/`, `js/`, `data/`, `assets/` 폴더를 그대로 GitHub Pages, Netlify, Cloudflare Pages, 일반 웹호스팅 등에 업로드하면 됩니다.

### 문의/수주(프로젝트 의뢰) 폼 동작 방식
1. **기본 모드 (`formspreeEndpoint` 비어 있음)**:
   - 제출 시 입력된 의뢰서가 `mailto:procam@naver.com` 형식으로 기본 메일 앱에 자동 연결됩니다.
   - 메일 앱이 없는 환경을 위해 **"의뢰서 내용 복사"** 버튼을 함께 제공합니다.
2. **외부 폼 서비스 연동 모드 (Formspree 권장)**:
   - [Formspree](https://formspree.io/)에서 무료 폼을 생성해 엔드포인트 URL(`https://formspree.io/f/xxxxxxx`)을 발급받습니다.
   - 관리자 페이지의 **사이트 · 문의 설정** 탭(또는 `data/config.json`의 `inquiry.formspreeEndpoint`)에 입력하고 저장하면, 페이지 이동 없이 온라인 AJAX 접수로 자동 전환됩니다.

---

## 3. Standalone `.exe` 빌드 (선택 사항)

Python이 설치되지 않은 PC에서도 관리자를 실행하려면 `admin/build_exe.bat`을 사용합니다.

```powershell
cd admin
pip install -r requirements.txt pyinstaller
.\build_exe.bat
```

빌드된 `IntrovisionAdmin.exe`를 `home2026/` 루트(또는 `admin/` 폴더)에 두고 실행하면 동일한 `data/`와 `assets/`를 관리합니다.
