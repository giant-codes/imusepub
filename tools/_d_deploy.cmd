@echo off
set DARKQUORA_SSH_KEY=%USERPROFILE%\.ssh\id_ed25519
cd /d c:\xampp\htdocs\darkquora
powershell -NoProfile -ExecutionPolicy Bypass -File "deploy\Deploy-DarkQuora.ps1" < "tools\_d_input.txt" 2>&1
echo DEPLOY_CMD_EXIT=%ERRORLEVEL%
