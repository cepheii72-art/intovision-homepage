# -*- coding: utf-8 -*-
"""
인트로비전(INTROVISION) 포트폴리오 & 사이트 설정 로컬 웹 관리자
- Flask + Pillow 기반 최소 의존성 구조
- 일반 Python 실행 및 PyInstaller standalone .exe 실행 모두 지원
- 홈페이지 실시간 미리보기(정적 파일 서빙) + 포트폴리오 CRUD + 순서 변경 + 이미지 업로드
"""

from __future__ import annotations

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
CONFIG_PATH = DATA_DIR / "config.json"
UPLOAD_DIR = PROJECT_ROOT / "assets" / "images"
ADMIN_CONFIG_PATH = ADMIN_DIR / "admin_config.json"

ALLOWED_EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp"}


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
def serve_home():
    return send_from_directory(PROJECT_ROOT, "index.html")


@app.get("/admin")
def serve_admin():
    return render_template("admin.html")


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
