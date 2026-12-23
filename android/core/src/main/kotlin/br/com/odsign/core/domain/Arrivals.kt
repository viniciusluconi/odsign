package br.com.odsign.core.domain

/** Em que ponto está a sessão para o que chega de fora do app: um arquivo do Compartilhar, um link ou um aviso tocado. */
enum class SessionStage {
    /** Abrindo: a conta ainda está sendo conferida. */
    STARTING,
    SIGNED_OUT,

    /** Conta ou usuário parado, ou app desatualizado: volta quando a conta for reativada ou o app, atualizado. */
    SUSPENDED,

    /** Entrou sem rede: as telas abrem, mas a conta ainda não carregou. */
    WITHOUT_ACCOUNT,
    READY,
}

/** Em que ponto está Preparar. */
enum class DraftStage {
    /** Fechado, ou já na confirmação do envio. */
    NONE,

    /** Aberto, sem nada escolhido. */
    EMPTY,
    EDITING,
    SENDING,
}

/**
 * O que fazer com o que chega de fora do app: nada se perde enquanto a conta carrega, a pessoa entra ou um envio termina, e
 * nada apaga o envelope em montagem sem perguntar.
 */
object Arrivals {
    /** O destino de um arquivo; [message] é o aviso, quando a pessoa precisa saber onde ele está. */
    enum class File(val message: String? = null) {
        /** Abre Preparar com ele. */
        START,

        /** Entra no envelope em montagem. */
        ADD("Documento adicionado ao envelope."),
        WAIT,
        WAIT_FOR_CONNECTION("Sem conexão com a internet. O documento abre quando a conta carregar."),
        WAIT_FOR_SENDING("O documento abre depois deste envio."),
        SIGN_IN("Entre na sua conta para enviar o documento."),
        REFUSE("O seu perfil não envia envelopes. Fale com o administrador da conta."),
        ;

        /** O arquivo fica guardado até a conta carregar, a pessoa entrar ou o envelope em envio sair ou fechar. */
        val waits: Boolean get() = this in setOf(WAIT, WAIT_FOR_CONNECTION, WAIT_FOR_SENDING, SIGN_IN)
    }

    enum class Link {
        OPEN,
        WAIT,

        /** Pergunta antes de descartar o envelope em montagem. */
        ASK,
    }

    fun file(session: SessionStage, draft: DraftStage, canSend: Boolean): File = when (session) {
        SessionStage.STARTING, SessionStage.SUSPENDED -> File.WAIT
        SessionStage.SIGNED_OUT -> File.SIGN_IN
        SessionStage.WITHOUT_ACCOUNT -> File.WAIT_FOR_CONNECTION
        SessionStage.READY -> when {
            !canSend -> File.REFUSE
            draft == DraftStage.SENDING -> File.WAIT_FOR_SENDING
            draft == DraftStage.NONE -> File.START
            else -> File.ADD
        }
    }

    /** O que está guardado, em Preparar: sem isso, quem não acha o documento compartilha de novo. */
    fun waitingNotice(filenames: List<String>): String? = when (filenames.size) {
        0 -> null
        1 -> "“${filenames[0]}” abre depois deste envelope."
        2 -> "“${filenames[0]}” e mais 1 documento abrem depois deste envelope."
        else -> "“${filenames[0]}” e mais ${filenames.size - 1} documentos abrem depois deste envelope."
    }

    fun link(session: SessionStage, draft: DraftStage): Link = when (session) {
        SessionStage.STARTING, SessionStage.SIGNED_OUT, SessionStage.SUSPENDED -> Link.WAIT
        SessionStage.WITHOUT_ACCOUNT, SessionStage.READY -> when (draft) {
            DraftStage.SENDING -> Link.WAIT
            DraftStage.EDITING -> Link.ASK
            DraftStage.NONE, DraftStage.EMPTY -> Link.OPEN
        }
    }
}
