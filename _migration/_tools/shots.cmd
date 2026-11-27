@echo off
rem Screenshots of imported pages via headless Edge.
rem 5 page types x light/dark, mobile viewport 390x844.

set "EDGE=C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
set "OUT=C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots\import-2026-10-27"
if not exist "%OUT%" mkdir "%OUT%"

call :shot home /
call :shot article /blog/vznosy-ip-2026/
call :shot calculator /calculators/finance/mortgage/
call :shot glossary /glossary/ndfl.html
call :shot unit /converters/unit-converter/kilogrammy-v-funty/
goto :eof

:shot
set "NAME=%~1"
set "PATH_CD=%~2"
"%EDGE%" --headless=new --disable-gpu --no-sandbox --user-data-dir="%TEMP%\cdshot-%NAME%-light" --hide-scrollbars --window-size=390,844 --screenshot="%OUT%\%NAME%-light-390x844.png" --virtual-time-budget=6000 "http://calcdocwp.local%PATH_CD%?cd_theme=light"
"%EDGE%" --headless=new --disable-gpu --no-sandbox --user-data-dir="%TEMP%\cdshot-%NAME%-dark" --hide-scrollbars --window-size=390,844 --screenshot="%OUT%\%NAME%-dark-390x844.png" --virtual-time-budget=6000 "http://calcdocwp.local%PATH_CD%?cd_theme=dark"
exit /b 0
