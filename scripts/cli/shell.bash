# Integração da CLI do Superadmin com o bash (docs/modulos/cli.md). O agente a carrega no primeiro prompt, depois dos arquivos
# de entrada do root, e ela só acrescenta marcas invisíveis à saída, que a tela lê para mostrar onde cada comando começa e
# termina, se deu certo e em que pasta (OSC 133, 633 e 7, as do VS Code, do iTerm2 e do Windows Terminal). O prompt, os
# atalhos e o histórico do root ficam como são; o histórico só passa a ser gravado a cada comando, e não na saída.

if [ -n "${BASH_VERSION-}" ] && [ -z "${__odsign_mark-}" ] && [ -n "${ODSIGN_CLI_MARK-}" ]; then
    # A chave vai em cada texto de comando: a saída de um programa não consegue se passar por um comando digitado.
    __odsign_mark=$ODSIGN_CLI_MARK
    unset ODSIGN_CLI_MARK
    __odsign_ran= __odsign_blank=' ' __odsign_last=

    __odsign_command() {
        local text
        text=$(HISTTIMEFORMAT= builtin history 1)
        # O que o histórico não guarda (começa com espaço, repete o anterior) vai sem texto: a tela o lê do que foi digitado.
        [ "$text" != "$__odsign_last" ] || text='0  '
        [[ $text =~ ^\ *[0-9]+[\ *]\ (.*)$ ]] || [[ $text =~ ^\ *[0-9]+\*?\ *(.*)$ ]] || return
        text=${BASH_REMATCH[1]:0:4000}
        text=${text//\\/\\\\}
        text=${text//$'\n'/\\x0a}
        text=${text//;/\\x3b}
        builtin printf '\e]633;E;%s;%s\a\e]133;C\a' "${text//[$'\001'-$'\037']/ }" "$__odsign_mark"
    }

    __odsign_before() {
        local code=$?
        if [ -n "$__odsign_ran" ]; then
            builtin printf '\e]133;D;%s\a' "$code"
            __odsign_ran=
        fi
        builtin history -a
        __odsign_last=$(HISTTIMEFORMAT= builtin history 1)
        return "$code"
    }

    __odsign_after() {
        local code=$? folder i char LC_ALL=C
        for ((i = 0; i < ${#PWD}; i++)); do
            char=${PWD:i:1}
            case $char in
                [a-zA-Z0-9/._~-]) folder+=$char ;;
                *) builtin printf -v char '%d' "'$char"; builtin printf -v char '%%%02X' "$((char & 255))"; folder+=$char ;;
            esac
        done
        builtin printf '\e]7;file://%s%s\a' "$HOSTNAME" "$folder"
        [[ $PS1 == *'133;A'* ]] || PS1='\[\e]133;A\a\]'$PS1'\[\e]133;B\a\]'
        return "$code"
    }

    # O que os arquivos do root puseram no PROMPT_COMMAND continua valendo, entre as nossas duas partes.
    __odsign_rest=()
    for __odsign_item in "${PROMPT_COMMAND[@]}"; do
        __odsign_item=${__odsign_item//'. "'*'/shell.bash"'/:}
        [[ $__odsign_item =~ ^[:\;[:space:]]*$ ]] || __odsign_rest+=("$__odsign_item")
    done
    unset PROMPT_COMMAND
    PROMPT_COMMAND=(__odsign_before "${__odsign_rest[@]}" __odsign_after)
    unset __odsign_rest __odsign_item
    # O PS0 sai entre o Enter e a execução. A conta no fim roda neste shell e diz ao próximo prompt que houve um comando.
    __odsign_last=$(HISTTIMEFORMAT= builtin history 1)
    PS0=${PS0-}'$(__odsign_command)${__odsign_blank:$((__odsign_ran=1)):0}'
    __odsign_after
fi
