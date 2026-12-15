@echo off
REM CPI Management and Technology - start the Laravel app with XAMPP PHP.
REM Start MySQL from the XAMPP Control Panel first.
cd /d "%~dp0"
echo Open http://127.0.0.1:8000 in your browser. Press Ctrl+C to stop.
"C:\xampp\php\php.exe" artisan serve --host=127.0.0.1 --port=8000
