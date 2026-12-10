@echo off
rem Starts the PCG RFID ID System at http://localhost:8001 (keep this window open).
rem Needs PHP 8.4+ (C:\php84) and MySQL running in the XAMPP Control Panel.
title PCG RFID ID System - http://localhost:8001
cd /d "%~dp0"

set "PHP=C:\php84\php.exe"
if not exist "%PHP%" set "PHP=php"

"%PHP%" -r "exit(version_compare(PHP_VERSION, '8.4.1', '>=') ? 0 : 1);"
if errorlevel 1 (
    echo PHP 8.4.1 or newer is needed. Install it to C:\php84 or put it first in PATH.
    pause
    exit /b 1
)

echo Opening http://localhost:8001 ...
start "" http://localhost:8001
"%PHP%" artisan serve --host=127.0.0.1 --port=8001
echo.
echo The server stopped.
pause
