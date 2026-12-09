@echo off
title PCG RFID Reader Bridge
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0ReaderBridge.ps1" %*
echo.
echo The reader bridge stopped.
pause
