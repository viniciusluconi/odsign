/** Formatos oferecidos no seletor de arquivos do Início e de Preparar. */
export function envelopeFileAccept(officeEnabled: boolean): string {
    const formats = '.pdf,.png,.jpg,.jpeg';
    return officeEnabled ? `${formats},.doc,.docx,.odt,.rtf,.txt` : formats;
}
