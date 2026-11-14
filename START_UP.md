After turning your PC back on, follow these steps:
1. Open Laragon.
    Click Start All and wait for MySQL to start.

2. Open your project in VS Code.

    Open this folder:
        C:\laragon\www\bibms

3. Start Laravel.
    Open Terminal → New Terminal, then run:
        cd C:\laragon\www\bibms
        php artisan serve --host=127.0.0.1 --port=8000

        Leave this terminal running.
4. Open the program locally.
    Visit this address in your browser and sign in:

        http://127.0.0.1:8000
5. Start the public showcase link when needed.
    Open a second terminal and run:
        ngrok http http://127.0.0.1:8000

        Leave this terminal running too. Share the HTTPS address beside “Forwarding.”
6. If ngrok displays a different address, update APP_URL in .env:
    APP_URL=https://YOUR-NGROK-ADDRESS
        Then open another terminal in the project folder and run:
        php artisan config:clear
        
Your existing accounts, announcements, images, and records remain saved after a normal shutdown. The current frontend build is already prepared.

When finished, press Ctrl+C in the ngrok and Laravel terminals, then click Stop All in Laragon. The public link works only while your PC and these services are running.