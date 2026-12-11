@echo off
setlocal
cd /d "%~dp0"
set "PHP_EXE=C:\laragon\bin\php\php-8.3.36-1-nts-Win32-vs16-x64\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php.exe"
echo Buka http://localhost:8000/ setelah server aktif.
echo Tekan Ctrl+C untuk menghentikan server.
"%PHP_EXE%" -S localhost:8000 -t public
pause
