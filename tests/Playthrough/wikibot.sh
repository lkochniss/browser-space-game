#!/bin/sh
# T-380: Konsolen-Demo in einer Kopie des Stands fuer den Wiki-Bot. Der Demo-Spielstand bleibt unberuehrt.
#   wikibot.sh start DIR   legt DIR/game (Kopie von HEAD), DIR/bot/wiki und DIR/bot/play an und startet ein neues Spiel
#   DIR/bot/play "Eingabe" schickt eine Zeile (leer = Enter) und gibt die neue Ausgabe zurueck
#   wikibot.sh stop DIR    beendet das Spiel
set -eu
cmd=$1
dir=$(mkdir -p "$2" && cd "$2" && pwd)
repo=$(cd "$(dirname "$0")/../.." && pwd)
name=wikibot-$(basename "$dir")
log=$dir/game/var/wikibot.log

new_output() {
    last=-1
    while now=$(wc -c < "$log") && [ "$now" != "$last" ]; do last=$now; sleep 2; done
    seen=$(cat "$dir/seen" 2>/dev/null || echo 0)
    tail -c +$((seen + 1)) "$log"
    echo "$now" > "$dir/seen"
}

case $cmd in
start)
    mkdir -p "$dir/game/var" "$dir/game/vendor" "$dir/bot"
    git -C "$repo" archive HEAD | tar -x -C "$dir/game"
    cp -r "$repo/docs/wiki" "$dir/bot/wiki"
    printf '#!/bin/sh\nexec sh "%s/tests/Playthrough/wikibot.sh" send "%s" "$@"\n' "$repo" "$dir" > "$dir/bot/play"
    chmod +x "$dir/bot/play"
    : > "$log"
    rm -f "$dir/seen"
    (cd "$repo" && docker compose run -d --rm --no-deps --name "$name" -u "$(id -u):$(id -g)" \
        -v "$dir/game:/var/www/html" -v "$repo/vendor:/var/www/html/vendor:ro" php \
        sh -c 'mkfifo /tmp/in && tail -f /tmp/in | php bin/console app:demo:run --env=demo --reset > var/wikibot.log 2>&1') > /dev/null
    sleep 5
    new_output
    ;;
send)
    docker exec "$name" sh -c 'printf "%s\n" "$1" > /tmp/in' sh "${3-}"
    sleep 1
    new_output
    ;;
stop)
    docker stop "$name" > /dev/null
    ;;
*)
    echo "start|send|stop DIR" >&2
    exit 1
    ;;
esac
