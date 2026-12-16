@echo off
"C:\Users\USER\AppData\Local\Python\pythoncore-3.14-64\python.exe" -I -S -B "%~dp0local-test-access.py" --inbox admin@fixture.invalid
if errorlevel 1 pause
