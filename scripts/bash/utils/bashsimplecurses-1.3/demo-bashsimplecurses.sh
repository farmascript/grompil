#!/usr/bin/env bash
# Start: bash demo-bashsimplecurses.sh
# Toetsen: p = pauze/hervatten, r = reset, q = stoppen, Ctrl+C = stoppen.
# Gebruikt de bestaande Bash Simple Curses 1.3 in utils/; geen installatie nodig.

# Deze oudere bibliotheek gebruikt oningevulde argumenten en foutcodes als
# onderdeel van haar werking. Start de demo daarom zonder errexit/nounset.
set +e +u

if [[ ${1-} == --help || ${1-} == -h ]]; then
    printf 'Gebruik: bash demo-bashsimplecurses.sh\n'
    printf 'p = pauze/hervatten, r = reset, q of Ctrl+C = stoppen.\n'
    exit 0
fi

if [[ ! -t 0 || ! -t 1 ]]; then
    printf 'Start deze demo rechtstreeks in een interactieve terminal.\n' >&2
    exit 1
fi

# demo_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P) || exit 1
# demo_library="$demo_dir/utils/bashsimplecurses-1.3/simple_curses.sh"
demo_dir=.
demo_library="$demo_dir/simple_curses.sh"
if [[ ! -r "$demo_library" ]]; then
    printf 'Bibliotheek niet gevonden: %s\n' "$demo_library" >&2
    exit 1
fi

demo_tty=$(stty -g) || exit 1
read -r demo_rows demo_cols < <(stty size)
if (( demo_rows < 22 || demo_cols < 64 )); then
    printf 'Maak je terminal minstens 64 kolommen breed en 22 regels hoog.\n' >&2
    exit 1
fi
if [[ -z ${TERM-} || $TERM == dumb ]] || ! tput cols > /dev/null 2>&1; then
    printf 'Deze demo vereist een terminal met tput-ondersteuning.\n' >&2
    exit 1
fi

demo_alternate=false
demo_cleanup() {
    local status=$?
    trap - EXIT INT TERM
    stty "$demo_tty" 2>/dev/null
    printf '\033(B\033[0m'
    tput cnorm
    if [[ $demo_alternate == true ]]; then
        tput rmcup
    else
        tput cup "$((demo_rows - 1))" 0
        printf '\n'
    fi
    if [[ -n ${BSC_BUFFER-} ]]; then rm -f -- "$BSC_BUFFER"; fi
    return "$status"
}
trap demo_cleanup EXIT

source "$demo_library" || exit 1
# Vervang de signal-handlers van de bibliotheek om ook stty te herstellen.
trap 'exit 130' INT
trap 'exit 143' TERM
if [[ -z ${BSC_BUFFER-} || ! -f $BSC_BUFFER ]]; then
    printf 'Het schermbufferbestand kon niet worden aangemaakt.\n' >&2
    exit 1
fi

demo_progress=0
demo_paused=false
demo_host=${HOSTNAME:-Linux}
BSC_ASCIIMODE=utf8

# main() tekent één scherm. De bibliotheek verzorgt de schermbuffer.
main() {
    read -r demo_rows demo_cols < <(stty size)
    if (( demo_rows < 22 || demo_cols < 64 )); then
        printf 'Terminal te klein: minimaal 64 x 22. Vergroot het venster; q = stoppen.\n'
        return 0
    fi

    local width=$((demo_cols - 2))
    local left_width=$(((width - 1) / 2))
    local right_width=$((width - left_width - 1))
    local state='actief' color=green
    if [[ $demo_paused == true ]]; then state='gepauzeerd'; color=yellow; fi

    set_position 1 0
    window 'Bash Simple Curses' yellow "$width" black
    append 'Een klein dashboard in Bash' center white black
    endwin

    set_position 1 6
    window 'Systeem' cyan "$left_width" black
    append "Host: ${demo_host:0:$((left_width - 9))}" left white black
    append "Tijd: $(date '+%H:%M:%S')" left white black
    append "Demo loopt: ${SECONDS}s" left white black
    endwin

    set_position "$((left_width + 2))" 6
    window 'Bediening' yellow "$right_width" black
    append 'p : pauze / hervatten' left yellow black
    append 'r : voortgang resetten' left cyan black
    append 'q : afsluiten' left green black
    endwin

    set_position 1 14
    window 'Gesimuleerde voortgang' "$color" "$width" black
    progressbar "$((width - 6))" "$demo_progress" 100 "$color" black
    append "$demo_progress% - $state" center white black
    endwin
}

# De 1.3-versie accepteert als main_loop-argument ook de naam van een functie.
# read wacht maximaal één seconde en verwerkt een toets zonder Enter.
demo_update() {
    local key
    if IFS= read -r -s -n 1 -t 1 key; then
        case $key in
            q|Q|$'\004') exit 0 ;;
            p|P)
                if [[ $demo_paused == true ]]; then demo_paused=false; else demo_paused=true; fi
                return 0
                ;;
            r|R) demo_progress=0; return 0 ;;
        esac
    fi
    if [[ $demo_paused == false ]]; then
        demo_progress=$(((demo_progress + 5) % 105))
    fi
    return 0
}

if tput smcup; then demo_alternate=true; fi
stty -echo -icanon min 1 time 0 || exit 1
main_loop demo_update
