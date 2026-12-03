@echo off
rem Lance CapAcademia en local : le site web ET la file d'attente (necessaire a la redaction des cours par l'IA).
rem Double-cliquez sur ce fichier, ou tapez : demarrer.bat
cd /d "%~dp0"
start "CapAcademia - site web" cmd /k php artisan serve
start "CapAcademia - file d'attente IA" cmd /k php artisan queue:work --timeout=10800
echo Site : http://127.0.0.1:8000  (gardez les deux fenetres ouvertes)
