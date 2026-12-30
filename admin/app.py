# -*- coding: utf-8 -*-
"""
인트로비전(INTROVISION) 포트폴리오 & 사이트 설정 로컬 웹 관리자
- Flask + Pillow 기반 최소 의존성 구조
- 일반 Python 실행 및 PyInstaller standalone .exe 실행 모두 지원
- 홈페이지 실시간 미리보기(정적 파일 서빙) + 포트폴리오 CRUD + 순서 변경 + 이미지 업로드
"""

from __future__ import annotations

import ftplib
import json
import os
import re
import socket
import sys
import threading
import time
import uuid
import webbrowser
from pathlib import Path
from typing import Any

from flask import Flask, jsonify, render_template, request, send_from_directory
from PIL import Image, ImageOps


def get_base_dir() -> Path:
    """실행 환경(PyInstaller .exe 또는 일반 스크립트)에 맞춰 admin 디렉토리 경로를 반환한다."""
    if getattr(sys, "frozen", False):
        return Path(sys.executable).resolve().parent
    return Path(__file__).resolve().parent


def get_project_root(admin_dir: Path) -> Path:
    """홈페이지 정적 파일과 data/ 폴더가 위치한 프로젝트 루트를 탐색한다."""
    if (admin_dir / "data" / "portfolio.json").exists():
        return admin_dir
    if (admin_dir.parent / "data" / "portfolio.json").exists():
        return admin_dir.parent
    return admin_dir.parent


def get_template_dir(admin_dir: Path) -> Path:
    """PyInstaller _MEIPASS 또는 로컬 templates 폴더 경로를 반환한다."""
    if getattr(sys, "frozen", False) and hasattr(sys, "_MEIPASS"):
        meipass_tpl = Path(sys._MEIPASS) / "templates"  # type: ignore[attr-defined]
        if meipass_tpl.exists():
            return meipass_tpl
    return admin_dir / "templates"


ADMIN_DIR = get_base_dir()
PROJECT_ROOT = get_project_root(ADMIN_DIR)
DATA_DIR = PROJECT_ROOT / "data"
PORTFOLIO_PATH = DATA_DIR / "portfolio.json"
VIDEOS_PATH = DATA_DIR / "videos.json"
CONFIG_PATH = DATA_DIR / "config.json"
UPLOAD_DIR = PROJECT_ROOT / "assets" / "images"
VIDEO_UPLOAD_DIR = PROJECT_ROOT / "assets" / "videos"
ADMIN_CONFIG_PATH = ADMIN_DIR / "admin_config.json"
FTP_CONFIG_PATH = ADMIN_DIR / "ftp_config.json"

ALLOWED_EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp"}
ALLOWED_VIDEO_EXTENSIONS = {".mp4", ".webm", ".mov"}
MAX_VIDEO_BYTES = 30 * 1024 * 1024  # 30MB


def load_json(path: Path, default: Any) -> Any:
    """JSON 파일을 안전하게 읽는다."""
    try:
        if not path.exists():
            return default
        with path.open("r", encoding="utf-8") as f:
            return json.load(f)
    except (OSError, json.JSONDecodeError):
        return default


def save_json_atomic(path: Path, payload: Any) -> None:
    """원자적(Atomic) 방식으로 JSON 파일을 저장해 손상을 방지한다."""
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp_path = path.with_suffix(path.suffix + ".tmp")
    with tmp_path.open("w", encoding="utf-8") as f:
        json.dump(payload, f, ensure_ascii=False, indent=2)
    os.replace(tmp_path, path)


def get_admin_settings() -> dict[str, Any]:
    defaults = {
        "host": "127.0.0.1",
        "port": 5050,
        "auto_open_browser": True,
        "max_image_width": 1600,
        "image_quality": 85,
    }
    loaded = load_json(ADMIN_CONFIG_PATH, {})
    if isinstance(loaded, dict):
        defaults.update(loaded)
    return defaults


def slugify_id(text: str) -> str:
    """제목 기반 안전한 ID를 생성한다."""
    cleaned = re.sub(r"[^a-zA-Z0-9]+", "-", (text or "").strip().lower()).strip("-")
    suffix = uuid.uuid4().hex[:6]
    return f"{cleaned[:24]}-{suffix}" if cleaned else f"project-{suffix}"


def normalize_order(items: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """배열 순서에 맞춰 order 필드를 1부터 재부여한다."""
    for idx, item in enumerate(items, start=1):
        item["order"] = idx
    return items


app = Flask(__name__, template_folder=str(get_template_dir(ADMIN_DIR)))
app.config["MAX_CONTENT_LENGTH"] = 20 * 1024 * 1024  # 업로드 최대 20MB


# ---------------------------------------------------------------------------
# 페이지 및 정적 파일 서빙 (실시간 미리보기)
# ---------------------------------------------------------------------------
@app.get("/")
@app.get("/index.html")
def serve_home():
    return send_from_directory(PROJECT_ROOT, "index.html")


@app.get("/works.html")
@app.get("/works")
def serve_works():
    return send_from_directory(PROJECT_ROOT, "works.html")


@app.get("/videos.html")
@app.get("/videos")
def serve_videos():
    return send_from_directory(PROJECT_ROOT, "videos.html")


@app.get("/robots.txt")
def serve_robots():
    return send_from_directory(PROJECT_ROOT, "robots.txt")


@app.get("/sitemap.xml")
def serve_sitemap():
    return send_from_directory(PROJECT_ROOT, "sitemap.xml")


@app.get("/admin")
def serve_admin():
    return render_template("admin.html")


@app.get("/admin/manual")
@app.get("/admin/manual.html")
def serve_admin_manual():
    return send_from_directory(ADMIN_DIR, "manual.html")


@app.get("/css/<path:filename>")
def serve_css(filename: str):
    return send_from_directory(PROJECT_ROOT / "css", filename)


@app.get("/js/<path:filename>")
def serve_js(filename: str):
    return send_from_directory(PROJECT_ROOT / "js", filename)


@app.get("/data/<path:filename>")
def serve_data(filename: str):
    return send_from_directory(DATA_DIR, filename)


@app.get("/assets/<path:filename>")
def serve_assets(filename: str):
    return send_from_directory(PROJECT_ROOT / "assets", filename)


# ---------------------------------------------------------------------------
# 포트폴리오 CRUD API
# ---------------------------------------------------------------------------
@app.get("/api/portfolio")
def api_get_portfolio():
    items = load_json(PORTFOLIO_PATH, [])
    if not isinstance(items, list):
        items = []
    items.sort(key=lambda x: x.get("order", 999))
    return jsonify(items)


@app.post("/api/portfolio")
def api_create_portfolio():
    payload = request.get_json(silent=True) or {}
    title = str(payload.get("title", "")).strip()
    if not title:
        return jsonify({"error": "프로젝트 제목은 필수입니다."}), 400

    items = load_json(PORTFOLIO_PATH, [])
    if not isinstance(items, list):
        items = []

    new_item = {
        "id": slugify_id(payload.get("id") or title),
        "order": len(items) + 1,
        "title": title,
        "subtitle": str(payload.get("subtitle", "")).strip(),
        "category": str(payload.get("category", "EXHIBITION")).strip(),
        "client": str(payload.get("client", "")).strip(),
        "year": str(payload.get("year", "2026")).strip(),
        "thumbnail": str(payload.get("thumbnail", "")).strip(),
        "gallery": [str(g).strip() for g in (payload.get("gallery") or []) if str(g).strip()],
        "summary": str(payload.get("summary", "")).strip(),
        "challenge": str(payload.get("challenge", "")).strip(),
        "solution": str(payload.get("solution", "")).strip(),
        "deliverables": [str(d).strip() for d in (payload.get("deliverables") or []) if str(d).strip()],
        "credits": payload.get("credits") if isinstance(payload.get("credits"), list) else [],
        "videoUrl": str(payload.get("videoUrl", "")).strip(),
        "featured": bool(payload.get("featured", False)),
    }

    items.append(new_item)
    normalize_order(items)
    save_json_atomic(PORTFOLIO_PATH, items)
    return jsonify(new_item), 201


@app.put("/api/portfolio/<item_id>")
def api_update_portfolio(item_id: str):
    payload = request.get_json(silent=True) or {}
    title = str(payload.get("title", "")).strip()
    if not title:
        return jsonify({"error": "프로젝트 제목은 필수입니다."}), 400

    items = load_json(PORTFOLIO_PATH, [])
    if not isinstance(items, list):
        return jsonify({"error": "포트폴리오 데이터 형식이 올바르지 않습니다."}), 500

    target = next((x for x in items if x.get("id") == item_id), None)
    if target is None:
        return jsonify({"error": "해당 프로젝트를 찾을 수 없습니다."}), 404

    target.update(
        {
            "title": title,
            "subtitle": str(payload.get("subtitle", "")).strip(),
            "category": str(payload.get("category", "EXHIBITION")).strip(),
            "client": str(payload.get("client", "")).strip(),
            "year": str(payload.get("year", "")).strip(),
            "thumbnail": str(payload.get("thumbnail", "")).strip(),
            "gallery": [str(g).strip() for g in (payload.get("gallery") or []) if str(g).strip()],
            "summary": str(payload.get("summary", "")).strip(),
            "challenge": str(payload.get("challenge", "")).strip(),
            "solution": str(payload.get("solution", "")).strip(),
            "deliverables": [str(d).strip() for d in (payload.get("deliverables") or []) if str(d).strip()],
            "credits": payload.get("credits") if isinstance(payload.get("credits"), list) else [],
            "videoUrl": str(payload.get("videoUrl", "")).strip(),
            "featured": bool(payload.get("featured", False)),
        }
    )

    save_json_atomic(PORTFOLIO_PATH, items)
    return jsonify(target)


@app.delete("/api/portfolio/<item_id>")
def api_delete_portfolio(item_id: str):
    items = load_json(PORTFOLIO_PATH, [])
    if not isinstance(items, list):
        return jsonify({"error": "포트폴리오 데이터 형식이 올바르지 않습니다."}), 500

    filtered = [x for x in items if x.get("id") != item_id]
    if len(filtered) == len(items):
        return jsonify({"error": "삭제할 프로젝트를 찾을 수 없습니다."}), 404

    normalize_order(filtered)
    save_json_atomic(PORTFOLIO_PATH, filtered)
    return jsonify({"deleted": item_id, "remaining": len(filtered)})


@app.post("/api/portfolio/reorder")
def api_reorder_portfolio():
    payload = request.get_json(silent=True) or {}
    order_ids = payload.get("ids")
    if not isinstance(order_ids, list):
        return jsonify({"error": "ids 배열이 필요합니다."}), 400

    items = load_json(PORTFOLIO_PATH, [])
    by_id = {x.get("id"): x for x in items}
    reordered = [by_id[i] for i in order_ids if i in by_id]
    remaining = [x for x in items if x.get("id") not in set(order_ids)]
    final_list = reordered + remaining
    normalize_order(final_list)
    save_json_atomic(PORTFOLIO_PATH, final_list)
    return jsonify(final_list)


# ---------------------------------------------------------------------------
# 이미지 업로드 및 자동 리사이즈 API
# ---------------------------------------------------------------------------
@app.post("/api/upload")
def api_upload_image():
    if "file" not in request.files:
        return jsonify({"error": "업로드할 파일이 없습니다."}), 400

    file = request.files["file"]
    if not file.filename:
        return jsonify({"error": "파일 이름이 비어 있습니다."}), 400

    ext = Path(file.filename).suffix.lower()
    if ext not in ALLOWED_EXTENSIONS:
        return jsonify({"error": "지원하지 않는 형식입니다. (jpg, jpeg, png, webp만 가능)"}), 400

    settings = get_admin_settings()
    max_width = int(settings.get("max_image_width", 1600))
    quality = int(settings.get("image_quality", 85))

    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    stem = re.sub(r"[^a-zA-Z0-9_-]+", "_", Path(file.filename).stem).strip("_") or "upload"
    unique_name = f"{stem}_{uuid.uuid4().hex[:8]}.jpg"
    save_path = UPLOAD_DIR / unique_name

    try:
        img = Image.open(file.stream)
        img = ImageOps.exif_transpose(img)
        if img.mode in ("RGBA", "LA", "P"):
            bg = Image.new("RGB", img.size, (255, 255, 255))
            if img.mode == "P":
                img = img.convert("RGBA")
            bg.paste(img, mask=img.split()[-1] if "A" in img.mode else None)
            img = bg
        elif img.mode != "RGB":
            img = img.convert("RGB")

        if img.width > max_width:
            new_h = max(1, int(img.height * (max_width / img.width)))
            img = img.resize((max_width, new_h), Image.Resampling.LANCZOS)

        img.save(save_path, "JPEG", quality=quality, optimize=True)
    except Exception as exc:
        return jsonify({"error": f"이미지 처리 중 오류가 발생했습니다: {exc}"}), 400

    rel_path = f"assets/images/{unique_name}"
    return jsonify({"path": rel_path, "filename": unique_name, "width": img.width, "height": img.height}), 201


@app.post("/api/upload/video")
def api_upload_video():
    if "file" not in request.files:
        return jsonify({"error": "업로드할 동영상 파일이 없습니다."}), 400

    file = request.files["file"]
    if not file.filename:
        return jsonify({"error": "파일 이름이 비어 있습니다."}), 400

    ext = Path(file.filename).suffix.lower()
    if ext not in ALLOWED_VIDEO_EXTENSIONS:
        return jsonify({"error": "지원하지 않는 형식입니다. (mp4, webm, mov만 가능)"}), 400

    # 용량 확인 (30MB 이하)
    file.stream.seek(0, os.SEEK_END)
    size_bytes = file.stream.tell()
    file.stream.seek(0)
    if size_bytes <= 0:
        return jsonify({"error": "빈 파일은 업로드할 수 없습니다."}), 400
    if size_bytes > MAX_VIDEO_BYTES:
        return jsonify({"error": "동영상 용량은 최대 30MB 이하만 업로드할 수 있습니다."}), 400

    VIDEO_UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    stem = re.sub(r"[^a-zA-Z0-9_-]+", "_", Path(file.filename).stem).strip("_") or "video"
    unique_name = f"{stem}_{uuid.uuid4().hex[:8]}{ext}"
    save_path = VIDEO_UPLOAD_DIR / unique_name

    try:
        file.save(save_path)
    except Exception as exc:
        return jsonify({"error": f"동영상 저장 중 오류가 발생했습니다: {exc}"}), 500

    rel_path = f"assets/videos/{unique_name}"
    size_mb = round(size_bytes / (1024 * 1024), 2)
    return jsonify({"path": rel_path, "filename": unique_name, "sizeMB": size_mb}), 201


# ---------------------------------------------------------------------------
# 사이트 / 문의 설정 API
# ---------------------------------------------------------------------------
@app.get("/api/config")
def api_get_config():
    return jsonify(load_json(CONFIG_PATH, {}))


@app.put("/api/config")
def api_update_config():
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "올바른 JSON 객체가 필요합니다."}), 400
    save_json_atomic(CONFIG_PATH, payload)
    return jsonify(payload)


# ---------------------------------------------------------------------------
# Videos CRUD API
# ---------------------------------------------------------------------------
@app.get("/api/videos")
def api_get_videos():
    items = load_json(VIDEOS_PATH, [])
    if not isinstance(items, list):
        items = []
    items.sort(key=lambda x: x.get("order", 999))
    return jsonify(items)


@app.post("/api/videos")
def api_create_video():
    payload = request.get_json(silent=True) or {}
    title = str(payload.get("title", "")).strip()
    if not title:
        return jsonify({"error": "영상 제목은 필수입니다."}), 400
    items = load_json(VIDEOS_PATH, [])
    if not isinstance(items, list):
        items = []
    new_item = {
        "id": slugify_id(title),
        "order": len(items) + 1,
        "title": title,
        "category": str(payload.get("category", "")).strip(),
        "year": str(payload.get("year", "")).strip(),
        "videoUrl": str(payload.get("videoUrl", "")).strip(),
        "thumbnail": str(payload.get("thumbnail", "")).strip(),
        "desc": str(payload.get("desc", "")).strip(),
    }
    items.append(new_item)
    save_json_atomic(VIDEOS_PATH, items)
    return jsonify(new_item), 201


@app.put("/api/videos/<item_id>")
def api_update_video(item_id: str):
    payload = request.get_json(silent=True) or {}
    title = str(payload.get("title", "")).strip()
    if not title:
        return jsonify({"error": "영상 제목은 필수입니다."}), 400
    items = load_json(VIDEOS_PATH, [])
    target = next((x for x in items if x.get("id") == item_id), None)
    if target is None:
        return jsonify({"error": "해당 영상을 찾을 수 없습니다."}), 404
    target.update(
        {
            "title": title,
            "category": str(payload.get("category", "")).strip(),
            "year": str(payload.get("year", "")).strip(),
            "videoUrl": str(payload.get("videoUrl", "")).strip(),
            "thumbnail": str(payload.get("thumbnail", "")).strip(),
            "desc": str(payload.get("desc", "")).strip(),
        }
    )
    save_json_atomic(VIDEOS_PATH, items)
    return jsonify(target)


@app.delete("/api/videos/<item_id>")
def api_delete_video(item_id: str):
    items = load_json(VIDEOS_PATH, [])
    filtered = [x for x in items if x.get("id") != item_id]
    if len(filtered) == len(items):
        return jsonify({"error": "삭제할 영상을 찾을 수 없습니다."}), 404
    normalize_order(filtered)
    save_json_atomic(VIDEOS_PATH, filtered)
    return jsonify({"deleted": item_id, "remaining": len(filtered)})


@app.post("/api/videos/reorder")
def api_reorder_videos():
    payload = request.get_json(silent=True) or {}
    order_ids = payload.get("ids")
    if not isinstance(order_ids, list):
        return jsonify({"error": "ids 배열이 필요합니다."}), 400
    items = load_json(VIDEOS_PATH, [])
    by_id = {x.get("id"): x for x in items}
    reordered = [by_id[i] for i in order_ids if i in by_id]
    remaining = [x for x in items if x.get("id") not in set(order_ids)]
    final_list = reordered + remaining
    normalize_order(final_list)
    save_json_atomic(VIDEOS_PATH, final_list)
    return jsonify(final_list)


# ---------------------------------------------------------------------------
# Cafe24 FTP 자동 동기화 API (표준 라이브러리 ftplib 사용)
# ---------------------------------------------------------------------------
def _ftp_ensure_dir(ftp: ftplib.FTP, remote_dir: str) -> None:
    """원격 디렉터리가 없으면 단계별로 생성한다."""
    parts = [p for p in remote_dir.replace("\\", "/").split("/") if p]
    cur = ""
    for part in parts:
        cur = f"{cur}/{part}"
        try:
            ftp.cwd(cur)
        except ftplib.error_perm:
            try:
                ftp.mkd(cur)
            except ftplib.error_perm:
                pass
            ftp.cwd(cur)


def _collect_sync_files(mode: str) -> list[tuple[Path, str]]:
    """동기화 대상 로컬 파일과 원격 상대 경로 목록을 수집한다."""
    results: list[tuple[Path, str]] = []
    seen: set[str] = set()

    def add_file(local_path: Path) -> None:
        if not local_path.is_file():
            return
        rel = local_path.relative_to(PROJECT_ROOT).as_posix()
        if rel in seen:
            return
        # 민감 설정/임시 파일은 절대 업로드하지 않음
        if rel in (
            "contact_mail_config.php",
            "admin/auth_config.php",
            "admin/ftp_config.json",
            "admin/ftp_config.example.json",
            "admin/admin_config.json",
        ):
            return
        if rel.endswith((".tmp", ".pyc", ".log")):
            return
        seen.add(rel)
        results.append((local_path, rel))

    # 기본: 데이터 + 업로드 이미지/동영상
    for rel_file in ("data/portfolio.json", "data/videos.json", "data/config.json"):
        add_file(PROJECT_ROOT / rel_file)

    for rel_dir in ("assets/images", "assets/videos"):
        d = PROJECT_ROOT / rel_dir
        if d.is_dir():
            for p in sorted(d.rglob("*")):
                add_file(p)

    # 전체 모드: 정적 홈페이지 코드 및 PHP 파일 포함
    if mode == "all":
        for rel_file in ("index.html", "works.html", "videos.html", "robots.txt", "sitemap.xml", "contact_mail.php", "admin/index.php", "admin/api.php", "admin/.htaccess"):
            add_file(PROJECT_ROOT / rel_file)
        for rel_dir in ("css", "js", "PHPMailer"):
            d = PROJECT_ROOT / rel_dir
            if d.is_dir():
                for p in sorted(d.rglob("*")):
                    add_file(p)

    return results


@app.get("/api/ftp/config")
def api_get_ftp_config():
    cfg = load_json(FTP_CONFIG_PATH, {})
    if not isinstance(cfg, dict):
        cfg = {}
    return jsonify(
        {
            "host": cfg.get("host", ""),
            "port": int(cfg.get("port", 21) or 21),
            "username": cfg.get("username", ""),
            "hasPassword": bool(cfg.get("password")),
            "use_tls": bool(cfg.get("use_tls", False)),
            "remote_root": cfg.get("remote_root", "/www"),
        }
    )


@app.put("/api/ftp/config")
def api_save_ftp_config():
    payload = request.get_json(silent=True) or {}
    existing = load_json(FTP_CONFIG_PATH, {})
    if not isinstance(existing, dict):
        existing = {}

    password = str(payload.get("password", ""))
    if password == "":
        password = str(existing.get("password", ""))

    cfg = {
        "host": str(payload.get("host", "")).strip(),
        "port": int(payload.get("port", 21) or 21),
        "username": str(payload.get("username", "")).strip(),
        "password": password,
        "use_tls": bool(payload.get("use_tls", False)),
        "remote_root": str(payload.get("remote_root", "/www")).strip() or "/www",
    }
    save_json_atomic(FTP_CONFIG_PATH, cfg)
    return jsonify(
        {
            "host": cfg["host"],
            "port": cfg["port"],
            "username": cfg["username"],
            "hasPassword": bool(cfg["password"]),
            "use_tls": cfg["use_tls"],
            "remote_root": cfg["remote_root"],
        }
    )


@app.post("/api/ftp/sync")
def api_ftp_sync():
    payload = request.get_json(silent=True) or {}
    mode = "all" if payload.get("mode") == "all" else "content"

    cfg = load_json(FTP_CONFIG_PATH, {})
    if not isinstance(cfg, dict):
        cfg = {}

    host = str(cfg.get("host", "")).strip()
    port = int(cfg.get("port", 21) or 21)
    username = str(cfg.get("username", "")).strip()
    password = str(cfg.get("password", ""))
    use_tls = bool(cfg.get("use_tls", False))
    remote_root = "/" + str(cfg.get("remote_root", "/www")).strip("/")

    if not host or not username or not password:
        return jsonify({"error": "FTP 호스트, 아이디, 비밀번호를 먼저 저장해 주세요."}), 400

    targets = _collect_sync_files(mode)
    uploaded: list[str] = []
    skipped = 0
    errors: list[str] = []

    ftp: ftplib.FTP | None = None
    try:
        ftp = ftplib.FTP_TLS() if use_tls else ftplib.FTP()
        ftp.encoding = "utf-8"
        ftp.connect(host, port, timeout=20)
        ftp.login(username, password)
        if use_tls and isinstance(ftp, ftplib.FTP_TLS):
            ftp.prot_p()
        ftp.set_pasv(True)

        # 디렉터리 캐시
        ensured_dirs: set[str] = set()
        for local_path, rel in targets:
            remote_path = f"{remote_root}/{rel}".replace("//", "/")
            remote_dir = "/".join(remote_path.split("/")[:-1])
            remote_name = remote_path.split("/")[-1]
            try:
                if remote_dir not in ensured_dirs:
                    _ftp_ensure_dir(ftp, remote_dir)
                    ensured_dirs.add(remote_dir)
                else:
                    ftp.cwd(remote_dir)

                local_size = local_path.stat().st_size
                # JSON/HTML/CSS/JS/PHP는 항상 최신본 업로드, 미디어는 크기 동일 시 건너뜀
                is_media = rel.startswith(("assets/images/", "assets/videos/"))
                if is_media:
                    try:
                        remote_size = ftp.size(remote_name)
                        if remote_size is not None and int(remote_size) == local_size:
                            skipped += 1
                            continue
                    except Exception:
                        pass

                with local_path.open("rb") as fh:
                    ftp.storbinary(f"STOR {remote_name}", fh)
                uploaded.append(rel)
            except Exception as exc:
                errors.append(f"{rel}: {exc}")

    except Exception as exc:
        return jsonify({"error": f"Cafe24 FTP 연결 실패: {exc}"}), 502
    finally:
        if ftp is not None:
            try:
                ftp.quit()
            except Exception:
                try:
                    ftp.close()
                except Exception:
                    pass

    return jsonify(
        {
            "mode": mode,
            "total": len(targets),
            "uploaded": uploaded,
            "uploadedCount": len(uploaded),
            "skipped": skipped,
            "errors": errors,
        }
    )


def open_browser_later(url: str) -> None:
    time.sleep(0.9)
    try:
        webbrowser.open(url)
    except Exception:
        pass


def get_local_ip() -> str:
    """같은 Wi-Fi의 모바일 기기에서 접속할 수 있도록 로컬 LAN IP를 조회한다."""
    sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        sock.connect(("8.8.8.8", 80))
        return str(sock.getsockname()[0])
    except OSError:
        return "127.0.0.1"
    finally:
        sock.close()


if __name__ == "__main__":
    cfg = get_admin_settings()
    host = str(cfg.get("host", "0.0.0.0"))
    port = int(cfg.get("port", 5050))
    local_ip = get_local_ip()
    pc_admin_url = f"http://127.0.0.1:{port}/admin"

    print(f"[INTROVISION 관리자] 프로젝트 경로: {PROJECT_ROOT}")
    print(f"[INTROVISION 관리자] PC 관리자 주소: {pc_admin_url}")
    print(f"[INTROVISION 관리자] PC 홈페이지 미리보기: http://127.0.0.1:{port}/")
    if local_ip != "127.0.0.1":
        print(f"[INTROVISION 관리자] 모바일(같은 Wi-Fi) 홈페이지: http://{local_ip}:{port}/")
        print(f"[INTROVISION 관리자] 모바일(같은 Wi-Fi) 관리자: http://{local_ip}:{port}/admin")

    if cfg.get("auto_open_browser", True):
        threading.Thread(target=open_browser_later, args=(pc_admin_url,), daemon=True).start()

    app.run(host=host, port=port, debug=False)
