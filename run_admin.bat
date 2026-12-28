@echo off
chcp 65001 > nul
echo [INTROVISION] 포트폴리오 로컬 관리자를 시작합니다...
python "%~dp0admin\app.py"
pause
