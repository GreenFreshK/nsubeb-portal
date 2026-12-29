@echo off
rem Starts the portal database (port 3387) in a window of its own. Keep that window open; close it only with stop-database.cmd.
cd /d "%~dp0.."
netstat -ano | findstr /c:"127.0.0.1:3387" | findstr LISTENING >nul && (echo The database is already running. & pause & exit /b)
start "NSUBEB database - do not close, use tools\stop-database.cmd" C:\xampp\mysql\bin\mysqld.exe --no-defaults --basedir=C:/xampp/mysql "--datadir=%cd%\storage\phase5-db" --bind-address=127.0.0.1 --port=3387 --skip-name-resolve --local-infile=0 --innodb-buffer-pool-load-at-startup=0 --innodb-change-buffering=none --innodb-adaptive-hash-index=0 --log-error=phase5.err
echo Started. The portal can use it in a few seconds.
