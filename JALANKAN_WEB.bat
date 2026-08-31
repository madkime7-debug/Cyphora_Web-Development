@echo off
title JodohTani - Server Launcher
chcp 65001 >nul
cls

echo =======================================================
echo         MEMULAI WEBSITE JODOHTANI (LOCAL SERVER)       
echo =======================================================
echo.

set PHP_EXE=

:: 1. Cari PHP di Laragon
for /d %%D in (C:\laragon\bin\php\php-*) do (
    if exist "%%D\php.exe" (
        set "PHP_EXE=%%D\php.exe"
    )
)

:: 2. Cari PHP di XAMPP jika belum ketemu
if "%PHP_EXE%"=="" (
    if exist "C:\xampp\php\php.exe" (
        set "PHP_EXE=C:\xampp\php\php.exe"
    )
)

:: 3. Cek apakah PHP ada di PATH global sistem
if "%PHP_EXE%"=="" (
    where php >nul 2>nul
    if %errorlevel% equ 0 (
        set "PHP_EXE=php"
    )
)

if "%PHP_EXE%"=="" (
    echo [ERROR] PHP tidak ditemukan di Laragon, XAMPP, atau System PATH.
    echo Harap pastikan XAMPP atau Laragon sudah terpasang di komputer Anda.
    echo.
    pause
    exit /b 1
)

echo [OK] Menggunakan PHP: %PHP_EXE%
echo [OK] Membuka browser: http://localhost:8000/jodohtani/index.php
echo.
echo -------------------------------------------------------
echo Server berjalan di http://localhost:8000
echo Tekan CTRL + C di jendela ini untuk menghentikan server.
echo -------------------------------------------------------
echo.

start "" http://localhost:8000/jodohtani/index.php

"%PHP_EXE%" -S 127.0.0.1:8000 -t "%~dp0.."
