@echo off
chcp 65001 > nul
cd /d "%~dp0"
echo [INTROVISION] PyInstaller로 단일 실행 파일(.exe)을 빌드합니다...
echo 사전 필요: pip install -r requirements.txt pyinstaller
echo.
pyinstaller --onefile --add-data "templates;templates" --name "IntrovisionAdmin" app.py
echo.
echo 빌드 완료 시 dist\IntrovisionAdmin.exe 파일이 생성됩니다.
pause
