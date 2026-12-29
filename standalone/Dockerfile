# From the main folder:  docker build -f standalone/Dockerfile -t agent-reading-room .
# Run:  docker run -p 8080:80 -v /srv/reading-room:/data agent-reading-room
# /srv/reading-room holds config.php and catalog.csv, and must be writable for the web server (user 33).
FROM php:8.3-apache
COPY src /app/src
COPY standalone /app/standalone
COPY assets /app/assets
COPY languages /app/languages
RUN printf 'Alias /reading-room /app/standalone\n<Directory /app/standalone>\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/reading-room.conf \
 && printf 'post_max_size=13M\n' > "$PHP_INI_DIR/conf.d/reading-room.ini"
ENV READING_ROOM_CONFIG=/data/config.php
