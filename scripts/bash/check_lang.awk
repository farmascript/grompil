# Statische herkenning van t key, fn_menu_show key en ${l[key]}.
# Geen algemene Bash-parser: dynamische keys vragen een lang-check-annotatie.

function quote_at(s, limit,    i,c,q,depth,saved) {
    q = ""
    depth = 0
    for (i = 1; i < limit; i++) {
        c = substr(s, i, 1)
        if (c == "\\" && q != "'") { i++; continue }
        if (q == "'") { if (c == "'") q = ""; continue }
        if (substr(s, i, 2) == "$(") {
            saved[++depth] = q
            q = ""
            i++
            continue
        }
        if (c == "\"") { q = (q == "\"" ? "" : "\""); continue }
        if (q == "\"") continue
        if (c == "'") { q = "'"; continue }
        if (c == "(") saved[++depth] = q
        if (c == ")" && depth) q = saved[depth--]
    }
    return q
}

function comment_at(s,    i,previous) {
    for (i = 1; i <= length(s); i++) {
        if (substr(s, i, 1) != "#" || quote_at(s, i) != "") continue
        previous = substr(s, i - 1, 1)
        if (i == 1 || previous ~ /[[:space:];|&()]/) return i
    }
    return 0
}

function command_at(s, pos,    before) {
    if (quote_at(s, pos) != "") return 0
    before = substr(s, 1, pos - 1)
    sub(/[[:space:]]+$/, "", before)
    return before == "" || before ~ /[;|&(!]$/ ||
        before ~ /(^|[[:space:];])(if|elif|then|else|while|until|do|!)$/
}

# Leest een argument; de eigenschappen worden via arg_* teruggegeven.
function argument(s, pos,    c,q,value,closed) {
    while (substr(s, pos, 1) ~ /[[:space:]]/ && pos <= length(s)) pos++
    arg_literal = 1
    value = ""
    q = substr(s, pos, 1)
    if (q == "\"" || q == "'") {
        closed = 0
        for (pos++; pos <= length(s); pos++) {
            c = substr(s, pos, 1)
            if (c == q) { pos++; closed = 1; break }
            if (q == "\"" && c ~ /[$`]/) arg_literal = 0
            if (q == "\"" && c == "\\") {
                c = substr(s, ++pos, 1)
            }
            value = value c
        }
        if (!closed) arg_literal = 0
        # Aangeplakte variabelen/woorden maken het gehele argument dynamisch.
        c = substr(s, pos, 1)
        if (c != "" && c !~ /[[:space:];|&()<>]/) arg_literal = 0
    } else {
        while (pos <= length(s)) {
            c = substr(s, pos, 1)
            if (c ~ /[[:space:];|&()<>]/) break
            value = value c
            pos++
        }
        if (value !~ /^[[:alnum:]_.:-]+$/) arg_literal = 0
    }
    arg_end = pos
    arg_value = value
}

function line_at(s, pos,    prefix) {
    prefix = substr(s, 1, pos - 1)
    return first_line + gsub(/\n/, "\n", prefix)
}

function emit(key, colored, line) {
    printf "use\t%s\t%s\t%d\n", key, bestand, line
    if (colored && key !~ /_k$/)
        printf "color\t%s_c\t%s\t%d\n", key, bestand, line
}

function dynamic(expression, hints, colored, line,    count,keys,i) {
    dynamic_count++
    if (hints != "") {
        count = split(hints, keys, /[[:space:]]+/)
        for (i = 1; i <= count; i++) {
            if (keys[i] != "") emit(keys[i], colored, line)
        }
    } else {
        gsub(/[[:space:]]+/, " ", expression)
        printf "dynamic\t%s\t%s\t%d\n", expression, bestand, line
    }
}

function scan(s, hints,    base,start,after,prefix,name,pos,key,literal,colored,nextpos,subscript) {
    dynamic_count = 0
    base = 1
    while (match(substr(s, base), /(^|[[:space:];|&()])(fn_menu_show|t)[[:space:]]+/)) {
        start = base + RSTART - 1
        after = start + RLENGTH
        prefix = substr(s, start, RLENGTH)
        sub(/(fn_menu_show|t)[[:space:]]+$/, "", prefix)
        pos = start + length(prefix)
        name = substr(s, pos, after - pos)
        sub(/[[:space:]]+$/, "", name)
        base = after
        if (!command_at(s, pos)) continue

        argument(s, after)
        if (arg_value == "(" || substr(s, after, 1) == "(") continue
        colored = (name == "t")
        if (name == "t" && arg_literal && arg_value == "-nocol") {
            colored = 0
            argument(s, arg_end)
        }
        key = arg_value
        literal = arg_literal
        nextpos = arg_end
        if (name == "t") {
            argument(s, nextpos)
            if (arg_literal && arg_value == "-nocol") colored = 0
        }
        if (literal && key != "") emit(key, colored, line_at(s, pos))
        else dynamic(name " " substr(s, after), hints, colored, line_at(s, pos))
    }

    base = 1
    while (match(substr(s, base), /\$\{l\[[^]]+\]/)) {
        pos = base + RSTART - 1
        after = pos + RLENGTH
        subscript = substr(s, pos + 4, RLENGTH - 5)
        base = after
        if (quote_at(s, pos) == "'") continue
        sub(/^[[:space:]]+/, "", subscript)
        sub(/[[:space:]]+$/, "", subscript)
        if (subscript ~ /^"[[:alnum:]_.:-]+"$/ || subscript ~ /^'[[:alnum:]_.:-]+'$/)
            subscript = substr(subscript, 2, length(subscript) - 2)
        if (subscript ~ /^[[:alnum:]_.:-]+$/) emit(subscript, 0, line_at(s, pos))
        # Deze twee wrappers ontvangen hun keys via de hierboven gecontroleerde aanroepen.
        else if (bestand !~ /(^|\/)(fn_t|fn_menu_show)\.sh$/)
            dynamic("l[" subscript "]", hints, 0, line_at(s, pos))
    }
    if (hints != "" && !dynamic_count)
        printf "dynamic\tannotatie zonder dynamische aanroep\t%s\t%d\n", bestand, first_line
}

{
    sub(/\r$/, "")
    line = $0
    comment = comment_at(line)
    if (comment) {
        note = substr(line, comment)
        if (note ~ /^#[[:space:]]*lang-check:/) {
            sub(/^#[[:space:]]*lang-check:[[:space:]]*/, "", note)
            sub(/[[:space:]]+$/, "", note)
            hints = hints (hints == "" ? "" : " ") note
        }
        line = substr(line, 1, comment - 1)
    }
    if (buffer == "" && line ~ /^[[:space:]]*$/) next
    if (buffer == "") first_line = FNR
    if (line ~ /\\$/) {
        buffer = buffer substr(line, 1, length(line) - 1) "\n"
        next
    }
    scan(buffer line, hints)
    buffer = hints = ""
}

END {
    if (buffer != "") scan(buffer, hints)
    else if (hints != "")
        printf "dynamic\tannotatie zonder aanroep\t%s\t%d\n", bestand, FNR
}
