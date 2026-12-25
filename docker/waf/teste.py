#!/usr/bin/env python3
"""Os pedidos que o app recebe todo dia, passando pelo WAF da produção: nenhum pode ser barrado (403).

Sobe a mesma imagem, com as mesmas variáveis e regras do serviço "waf" do docker-compose.override.yml, na frente de um
servidor de mentira que responde 200 a tudo, e manda os pedidos das telas, dos aplicativos, da API e dos provedores, só
com dados fictícios. Falha se algum volta com 403 ou se um ataque conhecido passa (as exceções não podem abrir demais).
Só precisa do Docker e do Python 3, sem instalar nada. Uso: python3 docker/waf/teste.py [--todos]
"""

import base64
import json
import os
import pathlib
import random
import re
import struct
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zlib

RAIZ = pathlib.Path(__file__).resolve().parents[2]
NOME = f'odsign-waf-teste-{os.getpid()}'
TODOS = '--todos' in sys.argv
T = 'aB3dE5fG7hJ9kL1mN3pQ5rS7tU9vW1xY3zA5bC7dE9fG1hJ3kL5mN7pQ9rS1tU3v'
E = '0199f3a2-7b1c-7d2e-8f30-1a2b3c4d5e6f'


def docker(*args, check=True):
    r = subprocess.run(['docker', *args], capture_output=True, text=True)
    if check and r.returncode:
        sys.exit('docker ' + ' '.join(args[:3]) + ': ' + r.stderr.strip())
    return r.stdout.strip()


# ---------------------------------------------------------------- o WAF, como na produção
def servico_waf():
    """Imagem e variáveis do serviço waf, lidas do docker-compose.override.yml: o teste acompanha a produção."""
    texto = (RAIZ / 'docker-compose.override.yml').read_text(encoding='utf-8')
    bloco = re.search(r'^  waf:\n(.*?)^  \w', texto, re.S | re.M).group(1)
    imagem = re.search(r'^    image: (\S+)', bloco, re.M).group(1)
    ambiente = re.search(r'^    environment:\n((?:      .*\n)+)', bloco, re.M).group(1)
    return imagem, {k: v.strip().strip('"') for k, v in re.findall(r'^      (\w+): (.*)$', ambiente, re.M)}


def descer():
    docker('rm', '-f', NOME, NOME + '-app', check=False)
    docker('network', 'rm', NOME, check=False)


def subir():
    imagem, ambiente = servico_waf()
    tmp = pathlib.Path(tempfile.mkdtemp())
    tmp.chmod(0o755)
    (tmp / 'app.conf').write_text('events {}\nhttp { client_max_body_size 50m; server { listen 8000; location / { return 200 "ok"; } } }\n')
    # Aqui os dados são fictícios: o registro mostra a regra que barrou (na produção, só o método e a situação).
    modelo = (RAIZ / 'docker/waf/site.conf.template').read_text(encoding='utf-8')
    (tmp / 'site.conf.template').write_text(modelo.replace('error_log /dev/stderr crit;', 'error_log /dev/stderr info;'), encoding='utf-8')
    docker('network', 'create', NOME)
    docker('run', '-d', '--name', NOME + '-app', '--network', NOME, '--network-alias', 'app', '-v', f'{tmp}/app.conf:/app.conf:ro',
           '--entrypoint', 'nginx', imagem, '-c', '/app.conf', '-g', 'daemon off; error_log /dev/stderr crit; pid /tmp/app.pid;')
    variaveis = [x for k, v in ambiente.items() for x in ('-e', f'{k}={v}')]
    docker('run', '-d', '--name', NOME, '--network', NOME, '-p', '127.0.0.1::8080', *variaveis,
           '-v', f'{tmp}/site.conf.template:/etc/nginx/templates/conf.d/default.conf.template:ro',
           '-v', f'{RAIZ}/docker/waf/odsign-exclusions-before.conf:/etc/modsecurity.d/owasp-crs/plugins/odsign-exclusions-before.conf:ro', imagem)
    base = 'http://' + docker('port', NOME, '8080').splitlines()[0]
    for _ in range(60):
        try:
            if pedir(base, ('GET', '/up', {}, None)) == 200:
                return base
        except OSError:
            pass
        time.sleep(0.5)
    sys.exit('O WAF não subiu:\n' + docker('logs', '--tail', '30', NOME, check=False))


# ---------------------------------------------------------------- pedidos
NAVEGADOR = {
    'User-Agent': 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.2 Mobile/15E148 Safari/604.1',
    'Accept': 'text/html, application/xhtml+xml', 'Accept-Language': 'pt-BR,pt;q=0.9', 'X-Requested-With': 'XMLHttpRequest',
    'Sec-Fetch-Site': 'same-origin', 'Sec-Fetch-Mode': 'cors', 'Sec-Fetch-Dest': 'empty',
}


def pedir(base, pedido):
    metodo, caminho, cabecalhos, corpo = pedido
    # Um IP por pedido: o limite de entradas por minuto do WAF não entra nesta conta.
    ip = '.'.join(str(random.randint(1, 250)) for _ in range(4))
    r = urllib.request.Request(base + caminho, data=corpo, method=metodo, headers={**NAVEGADOR, 'Host': 'app.exemplo.test', 'X-ODSign-Client': ip, **cabecalhos})
    try:
        with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(r, timeout=30) as x:
            return x.status
    except urllib.error.HTTPError as e:
        return e.code


def js(metodo, caminho, dados, **cabecalhos):
    return metodo, caminho, {'Content-Type': 'application/json', **cabecalhos}, json.dumps(dados, ensure_ascii=False).encode()


def form(caminho, dados, **cabecalhos):
    return 'POST', caminho, {'Content-Type': 'application/x-www-form-urlencoded', **cabecalhos}, urllib.parse.urlencode(dados).encode()


def multi(caminho, campos, arquivos, **cabecalhos):
    b = '----WebKitFormBoundary' + uuid.uuid4().hex[:16]
    corpo = b''
    for k, v in campos:
        corpo += f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
    for campo, nome, tipo, dados in arquivos:
        nome = nome.replace('"', '%22')
        corpo += f'--{b}\r\nContent-Disposition: form-data; name="{campo}"; filename="{nome}"\r\nContent-Type: {tipo}\r\n\r\n'.encode() + dados + b'\r\n'
    return 'POST', caminho, {'Content-Type': f'multipart/form-data; boundary={b}', **cabecalhos}, corpo + f'--{b}--\r\n'.encode()


def get(caminho, **parametros):
    return 'GET', caminho + ('?' + urllib.parse.urlencode(parametros) if parametros else ''), {}, None


def png(semente, w=320, h=110):
    """Um traço à mão em PNG, como o que sai do quadro da assinatura."""
    sorte = random.Random(semente)
    tela = [bytearray(w * 4) for _ in range(h)]
    y = h / 2
    for x in range(8, w - 8):
        y = min(h - 6, max(5, y + sorte.uniform(-7, 7)))
        for dy in range(-2, 3):
            tela[int(y) + dy][x * 4:x * 4 + 4] = bytes((14, 19, 47, 255 - abs(dy) * 60))
    pedaco = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d))
    return b'\x89PNG\r\n\x1a\n' + pedaco(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 6, 0, 0, 0)) + pedaco(b'IDAT', zlib.compress(b''.join(b'\0' + bytes(l) for l in tela), 9)) + pedaco(b'IEND', b'')


def imagem(semente):
    return 'data:image/png;base64,' + base64.b64encode(png(semente)).decode()


def jwt(semente, *tamanhos):
    sorte = random.Random(semente)
    return '.'.join(base64.urlsafe_b64encode(sorte.randbytes(n)).decode().rstrip('=') for n in tamanhos)


def senha(semente):
    """Senha de gerenciador: 16 sinais do teclado, com símbolo."""
    sorte = random.Random(semente)
    return ''.join(sorte.choice('abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%^&*()-_=+[]{};:,.<>/?|~\'"`\\') for _ in range(16))


PDF = b'%PDF-1.7\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n' + random.Random(7).randbytes(4000) + b'\n%%EOF'
JPG = b'\xff\xd8\xff\xe0\x00\x10JFIF' + random.Random(8).randbytes(4000) + b'\xff\xd9'
ARQUIVOS = [
    'Contrato.pdf', "Contrato Joana D'Arc.pdf", 'Conta d’água.pdf', "Conta d'água (2ª via).pdf", 'RG; CPF; comprovante.pdf', 'Proposta=final.pdf',
    'Contrato & aditivo.pdf', 'Certidão nº 123 - 50%.pdf', 'CPF, RG e CNH + residência @2026 #1.pdf', 'boleto [2ª via] {pago}.pdf', 'Contrato "final".pdf',
    'procuração.php.pdf', '.pdf', 'WhatsApp Image 2026-12-22 at 10.22.33.pdf', 'Locação — Rua São João, 45 – apto 12.pdf',
]
# Prosa comum em português, no assunto, na mensagem, nos motivos, nos campos e nos nomes.
TEXTOS = [
    'Não concordo com a cláusula 7.', 'O valor está errado: era R$ 1.000,00 e veio R$ 9.000,00.',
    'Não reconheço este documento. Quem enviou? Meu e-mail é ana.souza@exemplo.com.br',
    'Favor corrigir: nome "Ana Souza" e endereço (Rua D’Ávila, 123 - apto 45); depois eu assino.',
    "Meu nome é Joana D'Ávila, não Joana Davila; corrija e envie de novo.",
    'Contrato de locação\nSão Paulo/SP, 22 de dezembro de 2026', 'Dra. Ana | OAB/DF 12.345', 'Imóvel na Rua das Flores, 10; Florianópolis/SC', '10% desc à vista ou 3x sem juros',
    'O contrato está em desacordo com a proposta de https://exemplo.com.br/proposta?id=123&versao=2',
    'Selecione outra data e altere a tabela de preços do anexo; o item 3 foi excluído.',
    'Já paguei! Vejam o comprovante... <anexo>', '1) prazo errado; 2) multa de 20% > 10%; 3) falta o anexo I', 'Assinei outro ontem -- este é repetido',
    'Union Comércio Ltda não é mais minha empresa; select a correta: Alfa & Beta S/A', 'Não quero assinar pois o arquivo /anexo/contrato.pdf não abre',
    'Não vou assinar;\nmotivo: valor\n- item 1\n- item 2 = 0',
    'Olá, tudo bem?\n\nSegue o contrato de prestação de serviços (nº 045/2026) para a sua assinatura.\n\nDúvidas: (11) 4002-8922 ou contato@exemplo.com.br\n\nAtenciosamente,\nJoão & Maria Advogados | OAB/SP 123.456',
    'Prezados,\r\nConforme combinado em 22/12/2026, às 14h30, segue o aditivo: a multa passa de 2% para 1,5% a.m. e o prazo de "30 dias" para "45 dias".\r\nO pagamento é por Pix (chave: financeiro@exemplo.com.br) ou boleto.',
    'Oi! 😊 Assine aqui, é rapidinho 👇 Qualquer coisa me chama no zap: https://wa.me/5511987654321?text=Oi%2C%20tudo%20bem%3F',
    'Senha do portão: 1234#; Wi-Fi: Casa=Azul', "Termo d'água e energia 'conforme NBR 5410'", 'Se for o caso, use a opção A ou B; se não, deixe em branco',
    'Autorizo a empresa a consultar o SPC/Serasa e o SCR (Banco Central)', 'Aluguel: 12 x R$ 2.500,00 = R$ 30.000,00', 'C:\\Documentos\\contrato final.docx',
    'O sistema deu erro: "Exception: arquivo inválido" ao abrir', 'Delete este envio e crie outro, por favor', 'Onde está o anexo? Não veio nada além do contrato!',
]
# Endereços que as pessoas colam em Links curtos: com o que vem de anúncio, planilha, mapa, formulário e conversa.
ENDERECOS = [
    'https://www.exemplo.com.br/catalogo/verao?utm_source=instagram&utm_medium=social&utm_campaign=[Loja]%20Ver%C3%A3o%20|%20Promo&fbclid=IwAR0aB3-_x',
    'www.exemplo.com.br', 'exemplo.com.br/loja', 'https://wa.me/5511987654321?text=Oi%2C%20quero%20saber%20o%20pre%C3%A7o%20(tabela)%3B%20pode%20me%20mandar%3F',
    'https://docs.google.com/forms/d/e/1FAIpQLSd-aB3_xYz/viewform?usp=pp_url&entry.123=Ana+Souza&entry.456=S%C3%A3o+Paulo%2FSP',
    'https://docs.google.com/spreadsheets/d/1aB3dE5/edit?gid=0#gid=0', 'https://www.google.com/maps/place/Av.+Paulista,+1000/@-23.5613,-46.6565,17z/data=!3m1!4b1!4m6!3m5',
    'https://www.exemplo.com.br/busca?q=select+de+moda&ordem=preco;asc&filtro=cor:azul,tamanho:m', 'https://exemplo.com.br/index.php?option=com_content&view=article&id=12:contato',
    'https://exemplo.com.br/arquivos/contrato%20final%20(2).pdf', 'https://exemplo.com.br/redirecionar?url=https%3A%2F%2Foutro.com.br%2Fpagina%3Fa%3D1', 'https://exemplo.com.br/cgi-bin/etc/boleto.aspx?id=9&cmd=ver',
    'https://loja.exemplo.com.br/produto/caneca-d%27agua?cupom=10%25OFF', 'http://exemplo.com.br:8080/painel/', 'https://ação.com.br/promoção?nome=João&ref=#contato',
    'https://exemplo.com.br/' + 'categoria/' * 60 + '?sessao=' + 'aB3dE5' * 60, 'https://www.exemplo.com.br/pagina?', 'http://203.0.113.9/painel',
]
# Estes, só no campo do endereço: a pesquisa segue conferida pelo CRS.
ASPEROS = ['https://www.exemplo.com.br/cursos/sql-union-select-from', 'https://www.exemplo.com.br/baixar?arquivo=../contrato.pdf', "https://www.exemplo.com.br/busca?q='casa' or 'apto'='1", 'https://www.exemplo.com.br/aula/linux/etc/passwd', 'javascript:alert(1)']
NOMES = ["Joana D'Ávila", 'DF Engenharia Ltda', 'LS Tratores', 'Nice Modas; Nice Modas Filial', 'Env Transportes', 'SH Holding', 'José da Conceição dos Santos', "D'Angelo & Filhos Ltda.", 'Alfa Comércio e Serviços S/A', "Sant'Anna Imóveis - ME", 'Müller; Souza e Cia', 'Maria "Lia" Souza', 'Ana <Lia> Souza', 'AC/DC Eventos', 'Drop Table Café', 'Casa & Cia (filial 2)']


def rotulo(texto):
    return re.sub(r'\s+', ' ', texto)[:60]


def pedidos():
    a = f'/assinar/{T}'
    app = {'User-Agent': 'ODSign/1.5.0 (iPhone; iOS 26.2)', 'Authorization': 'Bearer ' + jwt(1, 40), 'X-Firebase-Token': jwt(2, 60, 700, 256)}
    api = {'User-Agent': 'GuzzleHttp/7', 'Authorization': 'Bearer ods_' + 'a1B2' * 10, 'Accept': 'application/json'}
    # Assinatura: a que a pessoa desenha, digita ou envia sempre chega como imagem.
    for i in range(12):
        dados = {'type': ('draw', 'style', 'upload')[i % 3], 'full_name': NOMES[i % len(NOMES)], 'initials': 'JD', 'signature': imagem(i), 'initials_image': imagem(100 + i), 'font': None, 'remember': True}
        yield 'assinatura', f'na página de assinatura, {i + 1}', js('POST', f'{a}/assinatura', dados)
        yield 'assinatura', f'em Configurações, {i + 1}', js('POST', '/configuracoes/assinatura', dados)
    for t in TEXTOS:
        yield 'motivo da recusa', rotulo(t), js('POST', f'{a}/recusar', {'reason': t})
        yield 'motivo da anulação', rotulo(t), js('POST', f'/envelopes/{E}/anular', {'reason': t})
        yield 'anulação pela API', rotulo(t), js('POST', f'/api/v1/envelopes/{E}/void', {'reason': t}, **api)
        yield 'anulação pelo app', rotulo(t), js('POST', f'/api/app/envelopes/{E}/void', {'reason': t}, **app)
        yield 'campo preenchido', rotulo(t), js('PUT', f'{a}/campos/{E}', {'value': t})
        yield 'Preparar', rotulo(t), js('PUT', f'/envelopes/{E}', {'subject': t[:100], 'message': t, 'recipients': [{'name': 'Ana', 'email': 'ana@exemplo.com.br', 'role': t[:60], 'message': t}], 'send': True})
        yield 'rascunho guardado sozinho', rotulo(t), js('PUT', f'/envelopes/{E}/rascunho', {'subject': t[:100], 'message': t, 'recipients': [{'name': 'Ana', 'email': 'ana@exemplo.com.br', 'role': t[:60], 'message': t}], 'tab': 'a1b2c3', 'seq': 1, 'base': 'f' * 32})
        yield 'envio pela API', rotulo(t), multi('/api/v1/envelopes', [('subject', t[:100]), ('message', t), ('recipients[0][name]', 'Ana'), ('recipients[0][email]', 'ana@exemplo.com.br')], [('files[]', 'Contrato.pdf', 'application/pdf', PDF)], **api)
        yield 'envio pelo app', rotulo(t), multi('/api/app/envelopes', [('subject', t[:100]), ('message', t), ('recipients[0][name]', 'Ana'), ('recipients[0][sign_as][]', 'other'), ('recipients[0][sign_as_label]', t[:60])], [('files[]', 'Contrato.pdf', 'application/pdf', PDF)], **app)
        yield 'modelo', rotulo(t), js('POST', f'/envelopes/{E}/salvar-modelo', {'name': t[:100], 'description': t})
        yield 'fale conosco do site', rotulo(t), js('POST', '/api/public/site/contact', {'name': 'Ana', 'email': 'ana@exemplo.com.br', 'subject': t[:100], 'message': t}, **{'X-Site-Key': 'k' * 40})
        yield 'busca', rotulo(t), get('/envelopes', busca=t[:100])
        yield 'mensagem do WhatsApp (Superadmin)', rotulo(t), js('PUT', '/superadmin/whatsapp/acoes/invite', {'text': t + ' {{link}} {{nome}} {{1}}', 'enabled': True})
        yield 'mensagem do SMS (Superadmin)', rotulo(t), js('PUT', '/superadmin/sms/acoes/invite', {'text': t + ' {link} {nome}', 'enabled': True})
        yield 'observação do parceiro (Superadmin)', rotulo(t), js('POST', '/superadmin/planos/parceiros', {'name': 'Parceiro', 'notes': t})
    for n in NOMES:
        yield 'nome no cadastro', n, js('POST', '/cadastro/dados', {'name': n, 'company': n, 'document': '11.222.333/0001-81', 'password': 'senha123', 'terms': True})
        yield 'nome no cadastro pelo app', n, js('POST', '/api/app/signup/details', {'name': n, 'company': n, 'password': 'senha123'}, **app)
        yield 'contato', n, js('POST', '/contatos', {'name': n, 'email': 'ana@exemplo.com.br', 'phone': '+55 11 98765-4321', 'company': n, 'tax_id': '529.982.247-25'})
        yield 'empresa', n, js('PUT', '/configuracoes/conta', {'name': n, 'document': '11.222.333/0001-81', 'email': 'ana@exemplo.com.br'})
        yield 'pasta', n, js('POST', '/pastas', {'name': n})
        yield 'usuário', n, js('POST', '/configuracoes/usuarios', {'name': n, 'email': 'ana@exemplo.com.br', 'role': 'sender'})
        yield 'cartão das faturas do uso', n, js('POST', '/configuracoes/plano/cartao', {'card_number': '4111 1111 1111 1111', 'card_expiry': '12/30', 'card_cvv': '123', 'card_name': n, 'holder_document': '529.982.247-25', 'holder_postal_code': '01310-100', 'holder_address_number': '100 A', 'holder_phone': '+55 11 98765-4321'})
        yield 'busca de contatos', n, get('/contatos', busca=n)
        yield 'sugestão de destinatário', n, get('/contatos/buscar', q=n)
    for n in ARQUIVOS:
        yield 'documento em Preparar', n, multi(f'/envelopes/{E}/documentos', [], [('files[]', n, 'application/pdf', PDF)])
        yield 'documento no Início', n, multi('/envelopes', [], [('files[]', n, 'application/pdf', PDF)])
        yield 'documento pedido a quem assina', n, multi(f'{a}/documentos-pedidos', [('request_id', 'rg')], [('file', n, 'application/pdf', PDF)])
        yield 'documento pela API', n, multi('/api/v1/envelopes', [('recipients[0][name]', 'Ana')], [('files[]', n, 'application/pdf', PDF)], **api)
        yield 'documento pelo app', n, multi('/api/app/envelopes', [('recipients[0][name]', 'Ana')], [('files[]', n, 'application/pdf', PDF)], **app)
        yield 'documento para a IA pelo app', n, multi('/api/app/ai-readings', [], [('files[0]', n, 'application/pdf', PDF)], **app)
        yield 'arquivo na verificação', n, multi('/', [], [('file', n, 'application/pdf', PDF)], Host='verificar.exemplo.test')
        yield 'arquivo na verificação (endereço antigo)', n, multi('/verificar', [], [('file', n, 'application/pdf', PDF)])
        yield 'planilha do envio em massa', n, multi(f'/modelos/{E}/envio-em-massa/conferir', [], [('file', n.replace('.pdf', '.csv'), 'text/csv', "nome;email\nJoana D'Ávila;joana@exemplo.com.br\n".encode())])
        yield 'foto do perfil', n, multi('/configuracoes/perfil/foto', [], [('avatar', n.replace('.pdf', '.jpg'), 'image/jpeg', JPG)])
        yield 'logotipo (Superadmin)', n, multi('/superadmin/sistema/configuracoes', [('platform_name', 'ODSign')], [('logo', n.replace('.pdf', '.png'), 'image/png', png(1))])
    yield 'certificado do selo (Superadmin)', 'e-CNPJ', multi('/superadmin/integracoes/selo/certificado', [('password', senha(3))], [('certificate', 'EMPRESA TESTE LTDA_11222333000181.pfx', 'application/x-pkcs12', PDF)])
    for camera in ['camera2 0, facing back', 'Câmera traseira', 'Back Dual Wide Camera', 'HD Pro Webcam C920 (046d:082d)', 'FaceTime HD Camera (Built-in) (05ac:8514)', 'OBS Virtual Camera']:
        meta = {'source': 'camera', 'auto': False, 'camera': camera, 'facing': 'environment', 'video': [1920, 1080], 'crop': [1200, 760], 'metrics': {'brightness': 131, 'glare': 0.01, 'edges': {'top': True}}, 'attempt': 1, 'device': 'mobile'}
        for lado in ('front', 'back', 'selfie'):
            yield 'foto do documento e selfie', f'{lado}, {camera}', multi(f'{a}/documento-pessoal', [('side', lado), ('document_type', 'rg'), ('meta', json.dumps(meta, ensure_ascii=False))], [('image', f'{lado}.jpg', 'image/jpeg', JPG)])
    for n in ['(11) 98765-4321', '+55 11 98765-4321', '5511987654321', '11 98765 4321']:
        yield 'entrar com o celular', n, js('POST', '/login/telefone', {'phone': n, 'remember': True, 'channel': 'whatsapp'})
        yield 'entrar com o celular', f'{n}, por SMS', js('POST', '/login/telefone', {'phone': n, 'channel': 'sms'})
        yield 'entrar com o celular pelo app', n, js('POST', '/api/app/auth/phone/code', {'phone': n, 'channel': 'whatsapp'}, **app)
        yield 'entrar com o celular pelo app', f'{n}, o código', js('POST', '/api/app/auth/phone/verify', {'phone': n, 'code': '123456', 'device': {'platform': 'ios', 'name': 'iPhone de Ana'}}, **app)
    # Senhas: a que o gerenciador inventa tem de tudo, e a pessoa não tem como saber qual sinal foi barrado.
    for i in range(60):
        s = senha(i)
        yield 'senha', f'entrar, {s}', js('POST', '/login', {'email': 'ana@exemplo.com.br', 'password': s, 'remember': True})
        yield 'senha', f'entrar pelo app, {s}', js('POST', '/api/app/auth/login', {'email': 'ana@exemplo.com.br', 'password': s, 'device_name': 'iPhone de Ana'}, **app)
        yield 'senha', f'cadastro, {s}', js('POST', '/cadastro/dados', {'name': 'Ana Souza', 'password': s})
        yield 'senha', f'cadastro pelo app, {s}', js('POST', '/api/app/signup/details', {'name': 'Ana Souza', 'password': s}, **app)
        yield 'senha', f'criar a senha, {s}', js('POST', f'/criar-senha/12/{"a1" * 16}?signature={"b2" * 32}', {'password': s, 'password_confirmation': s})
        yield 'senha', f'nova senha, {s}', js('POST', '/redefinir-senha', {'token': 'c3' * 32, 'email': 'ana@exemplo.com.br', 'password': s, 'password_confirmation': s})
        yield 'senha', f'nova senha pelo app, {s}', js('POST', '/api/app/auth/password/reset', {'email': 'ana@exemplo.com.br', 'code': '123456', 'password': s}, **app)
        yield 'senha', f'alterar a senha, {s}', js('PUT', '/configuracoes/senha', {'current_password': s, 'password': s, 'password_confirmation': s})
        yield 'senha', f'alterar a senha pelo app, {s}', js('PUT', '/api/app/profile/password', {'current_password': s, 'password': s, 'password_confirmation': s}, **app)
        yield 'senha', f'trocar o e-mail, {s}', js('POST', '/configuracoes/perfil/email', {'email': 'nova@exemplo.com.br', 'current_password': s})
        yield 'senha', f'trocar o e-mail pelo app, {s}', js('POST', '/api/app/profile/email', {'email': 'nova@exemplo.com.br', 'current_password': s}, **app)
        yield 'senha', f'trocar o celular, {s}', js('PUT', '/configuracoes/celular', {'phone': '+55 11 98765-4321', 'current_password': s})
        yield 'senha', f'confirmar o celular, {s}', js('POST', '/confirmar-celular/enviar', {'phone': '+55 11 98765-4321', 'channel': 'whatsapp', 'current_password': s})
        yield 'senha', f'duas etapas, {s}', js('POST', '/configuracoes/seguranca/duas-etapas', {'code': s[:20]})
        yield 'senha', f'vincular o Google, {s}', js('POST', '/google/vincular/senha', {'password': s})
        yield 'código de acesso ao documento', s, js('POST', f'{a}/codigo', {'code': s[:12]})
        yield 'código de acesso em Preparar', s, js('PUT', f'/envelopes/{E}', {'recipients': [{'name': 'Ana', 'access_code': s[:12]}]})
    for c in ['1234', 'casa123', 'Senha#2026!', 'D’Ávila-2026', "D'Avila 2026", '<3 familia', 'a=b;c', 'select * from']:
        yield 'código de acesso ao documento', c, js('POST', f'{a}/codigo', {'code': c})
    yield 'assinatura', 'aceite do termo', js('POST', f'{a}/consentimento', {})
    yield 'assinatura', 'CPF', js('POST', f'{a}/cpf', {'tax_id': '529.982.247-25'})
    yield 'assinatura', 'concluir com o código', js('POST', f'{a}/concluir', {'code': '123456', 'initials': True})
    for i in range(20):
        yield 'sessão', f'cookies do app, {i + 1}', ('GET', '/envelopes', {'Cookie': '; '.join(f'{n}={urllib.parse.quote(base64.b64encode(json.dumps({"iv": base64.b64encode(random.Random(i * 7 + k).randbytes(16)).decode(), "value": base64.b64encode(random.Random(i * 9 + k).randbytes(300)).decode(), "mac": "a1" * 32, "tag": ""}).encode()).decode())}' for k, n in enumerate(('XSRF-TOKEN', 'odsign-session', 'ods_fb')))}, None)
        yield 'sessão', f'aparelho com o Firebase, {i + 1}', js('POST', '/api/app/auth/firebase/refresh', {'refresh_token': jwt(i + 50, 200)}, **app)
    # Muita gente e texto no limite.
    pessoa = lambda i: {'id': i, 'type': 'signer', 'name': f'Pessoa {i}', 'role_name': None, 'routing_order': i + 1, 'channel': 'email', 'email': f'p{i}@exemplo.com.br', 'phone': None, 'auth_methods': ['link'], 'require_tax_id': True, 'contact_id': None, 'save_contact': False, 'sign_as': ['party', 'witness'], 'sign_as_label': None, 'initials': True,
                        'attachment_requests': [{'id': f'a{k}', 'name': 'Comprovante de residência', 'help': 'Dos últimos 90 dias', 'required': True} for k in range(10)]}
    longo = '\n'.join(TEXTOS)
    longo = (longo * (10000 // len(longo) + 1))[:10000]
    yield 'muita gente', 'Preparar, 50 pessoas com 10 documentos pedidos a cada uma', js('PUT', f'/envelopes/{E}', {'subject': 'Contrato', 'message': longo, 'recipients': [pessoa(i) for i in range(50)], 'send': True})
    campos = [('message', longo)] + [(f'recipients[{i}][{k}]', v) for i in range(50) for k, v in (('name', f'Pessoa {i}'), ('email', f'p{i}@exemplo.com.br'), ('type', 'signer'), ('routing_order', i + 1), ('channel', 'email'), ('initials', 1))]
    campos += [(f'fields[{i}][{k}]', v) for i in range(500) for k, v in (('type', 'signature'), ('recipient_index', i % 50), ('document_index', 0), ('page', 1), ('x', 60), ('y', 300), ('width', 120), ('height', 40))]
    yield 'muita gente', 'API, 50 pessoas com 10 campos cada uma', multi('/api/v1/envelopes', campos, [('files[]', f'Anexo {i}.pdf', 'application/pdf', PDF) for i in range(10)], **api)
    yield 'muita gente', '500 envelopes de uma vez', js('POST', '/envelopes/lote', {'action': 'delete', 'ids': [E] * 500})
    for nome, texto in {'mensagem de 10.000 letras': longo, 'mensagem com muitas linhas': 'item\r\n\r\n' * 1250}.items():
        yield 'texto longo', nome, js('PUT', f'/envelopes/{E}', {'message': texto, 'recipients': [{'name': texto[:150]}]})
    for agente in ('python-requests/2.32', 'axios/1.7.9', 'Java/21.0.2', 'okhttp/4.12.0', 'curl/8.5.0', 'PostmanRuntime/7.43.0', 'Go-http-client/2.0', 'n8n'):
        yield 'cliente da API', agente, ('GET', '/api/v1/envelopes?status=completed&per_page=50', {**api, 'User-Agent': agente}, None)
    yield 'leitor de PDF', 'documento em partes', ('GET', f'{a}/documentos/{E}', {'Range': 'bytes=0-65535', 'Accept': '*/*'}, None)
    # Webhook do cliente e provedores que chamam o app.
    for u in ['https://exemplo.com.br/webhooks/odsign?chave=abc&origem=1', 'https://hooks.zapier.com/hooks/catch/123/abc/', 'https://n8n.exemplo.com.br/webhook/0199f3a2-7b1c']:
        yield 'webhook do cliente', u, js('POST', '/configuracoes/api/webhooks', {'url': u, 'events': ['envelope.completed'], 'description': "Integração d'água"})
    meta = {'User-Agent': 'facebookexternalua', 'X-Hub-Signature-256': 'sha256=' + '0' * 64, 'Accept': '*/*'}
    mensagem = lambda **k: {'object': 'whatsapp_business_account', 'entry': [{'id': '111', 'changes': [{'field': 'messages', 'value': {'messaging_product': 'whatsapp', 'metadata': {'display_phone_number': '5511900001111', 'phone_number_id': '222'}, **k}}]}]}
    for n in NOMES + ['🌻 Ana 🌻', 'Ana ;-)', "D'J --"]:
        contato = [{'wa_id': '5511987654321', 'profile': {'name': n}}]
        yield 'WhatsApp: toque em Assinar', n, js('POST', '/webhooks/whatsapp', mensagem(contacts=contato, messages=[{'from': '5511987654321', 'id': 'wamid.HBgNNTUxMTk4NzY1NDMyMRUCABIYFjNFQjBDMDhDQzQ2NTVGQUUyNkU4AA==', 'timestamp': '1797975755', 'type': 'button', 'context': {'from': '5511900001111', 'id': 'wamid.X'}, 'button': {'text': 'Assinar', 'payload': 'odsign_assinar'}}]), **meta)
    for t in TEXTOS:
        yield 'WhatsApp: mensagem recebida', rotulo(t), js('POST', '/webhooks/whatsapp', mensagem(messages=[{'from': '5511987654321', 'id': 'wamid.X', 'timestamp': '1797975755', 'type': 'text', 'text': {'body': t}}]), **meta)
        yield 'WhatsApp pelo QR Code: evento', rotulo(t), js('POST', '/webhooks/whatsapp-qr', {'event': 'message.ack', 'session': 'default', 'payload': {'id': 'true_5511987654321@c.us_3EB0', 'body': t, 'ack': 2}}, **{'User-Agent': 'WAHA', 'X-Webhook-Hmac': 'a1' * 64})
    fluxo = {'flow_token': 'aB3' * 13 + 'x', 'cpf': '529.982.247-25', 'aceite': True, 'tipo': 'cnh', 'fotos': [{'file_name': 'IMG_1.jpg', 'mime_type': 'image/jpeg', 'sha256': 'q83vEjRWeJCrze8SNFZ4kKvN7xI0VniQq83vEjRWeJA=', 'id': '1234567890'}]}
    yield 'WhatsApp: formulário', 'CPF, aceite e foto', js('POST', '/webhooks/whatsapp', mensagem(messages=[{'from': '5511987654321', 'id': 'wamid.X', 'timestamp': '1797975755', 'type': 'interactive', 'context': {'id': 'wamid.X'}, 'interactive': {'type': 'nfm_reply', 'nfm_reply': {'name': 'flow', 'body': 'Sent', 'response_json': json.dumps(fluxo)}}}]), **meta)
    yield 'WhatsApp: situação', 'falha na entrega', js('POST', '/webhooks/whatsapp', mensagem(statuses=[{'id': 'wamid.X', 'status': 'failed', 'timestamp': '1797975755', 'recipient_id': '5511987654321', 'errors': [{'code': 131026, 'title': 'Message undeliverable', 'error_data': {'details': 'Message Undeliverable.'}, 'href': 'https://developers.facebook.com/docs/whatsapp/cloud-api/support/error-codes/'}]}]), **meta)
    yield 'WhatsApp: conferência do endereço', 'hub.challenge', get('/webhooks/whatsapp', **{'hub.mode': 'subscribe', 'hub.challenge': '1158201444', 'hub.verify_token': 'a1B2c3D4'})
    yield 'Asaas', 'pagamento confirmado', js('POST', '/webhooks/asaas', {'id': 'evt_1', 'event': 'PAYMENT_CONFIRMED', 'payment': {'id': 'pay_1', 'value': 23.8, 'description': "Plano Team (mensal) - D'Ávila & Filhos", 'externalReference': 'order:12', 'invoiceUrl': 'https://www.asaas.com/i/123', 'bankSlipUrl': 'https://www.asaas.com/b/pdf/123'}}, **{'User-Agent': 'Java/21', 'asaas-access-token': 'k' * 40})
    yield 'SMS Mais', 'situação da mensagem', js('POST', '/webhooks/smsmais/' + 'a1B2' * 8, {'id': '1', 'status': 'DELIVRD', 'mensagem': "ODSign: D'Ávila enviou um documento. https://app.exemplo.test/s/aB3dE5fG7hJ"}, **{'User-Agent': 'curl/8.5'})
    # Situação dos códigos da conta pela Comtele, no formato do Painel Novo (com a frase dela) e no do Antigo.
    comtele = '/webhooks/comtele/' + 'a1B2' * 8
    for situacao, frase in (('Delivered', 'A mensagem foi entregue com confirmação no aparelho do destinatário.'), ('Undeliverable', "Número inválido ou inexistente (operadora: 'Desconhecida')."), ('Rejected', 'Mensagem recusada pela operadora; tente novamente.')):
        yield 'Comtele', f'Painel Novo, {situacao}', js('POST', comtele, {'messageId': E, 'messageStatus': situacao, 'messageStatusDetails': frase, 'messageTag': 'ODSign', 'messageCustom': 'odsign-12-a1b2c3d4', 'messageType': 'Sms', 'webhookType': 'Status'}, **{'User-Agent': 'axios/1.7.9'})
        yield 'Comtele', f'Painel Antigo, {situacao}', js('POST', comtele, {'Sender': 'ODSign odsign-12-a1b2c3d4', 'Status': situacao, 'PhoneNumber': '5511987654321', 'StatusDate': '2026-12-25T12:00:05.000Z'}, **{'User-Agent': 'curl/8.5'})
    for i in range(20):
        yield 'credenciais da Comtele (Superadmin)', f'{i + 1}', js('PUT', '/superadmin/integracoes/comtele', {'active': True, 'credentials': {'api_key': str(uuid.UUID(bytes=random.Random(i + 40).randbytes(16), version=4)) if i % 2 else base64.b64encode(random.Random(i + 40).randbytes(48)).decode(), 'api': 'v4', 'sender': NOMES[i % len(NOMES)][:40], 'route': '17', 'webhook_token': 'a1B2' * 10}})
    # CLI do Superadmin: o ingresso e o serviço do servidor. O terminal em si não passa por aqui (docs/modulos/cli.md).
    yield 'CLI', 'ingresso', js('POST', '/superadmin/cli/ingresso', {})
    for i in range(20):
        sorte = random.Random(i + 900)
        assinado = {'User-Agent': 'ODSign-CLI', 'X-ODSign-Client': '203.0.113.9', 'X-ODSign-CLI': f"1797975755.{base64.urlsafe_b64encode(sorte.randbytes(18)).decode()}.{sorte.randbytes(32).hex()}"}
        yield 'CLI', f'conferência do acesso, {i + 1}', js('POST', '/api/cli', {'event': 'check', 'user': 7, 'session': base64.b64encode(sorte.randbytes(30)).decode().replace('/', 'a').replace('+', 'b'), 'data': {}}, **assinado)
        yield 'CLI', f'saída, {i + 1}', js('POST', '/api/cli', {'event': 'closed', 'user': 7, 'session': 'a1B2' * 10, 'data': {'reason': ('asked', 'restart', 'lost', 'expired')[i % 4], 'seconds': 61 * i}}, **assinado)
    # Entradas com o Google e a Apple, aplicativo conectado e links com origem.
    yield 'Google', 'volta da autorização', get('/login/google/retorno', state='a1' * 20, code='4/0AeanS0a-_' + 'b2' * 30, scope='email profile openid https://www.googleapis.com/auth/userinfo.profile https://www.googleapis.com/auth/userinfo.email', authuser='0', prompt='consent')
    yield 'Google', 'volta da autorização pelo app', get('/entrar/google/callback', state='a1' * 20, code='4/0AeanS0a-_' + 'b2' * 30, scope='email profile openid', hd='exemplo.com.br')
    yield 'Meta', 'volta da conexão do WhatsApp', get('/superadmin/whatsapp/meta/retorno', code='AQ' + 'Bx9-_' * 60, state='a1' * 20)
    yield 'Meta', 'conexão do WhatsApp cancelada', get('/superadmin/whatsapp/meta/retorno', error='access_denied', error_code='200', error_description='Permissions error', error_reason='user_denied', state='a1' * 20)
    yield 'Apple', 'volta da autorização', form('/login/apple/retorno', {'state': 'a1' * 20, 'code': 'c4f' * 15 + '.0.mrtu.' + 'x' * 22, 'id_token': jwt(5, 60, 500, 256), 'user': json.dumps({'name': {'firstName': "Joana", 'lastName': "D'Ávila"}, 'email': 'joana@exemplo.com.br'}, ensure_ascii=False)}, Origin='https://appleid.apple.com')
    yield 'aplicativo conectado', 'pedido', get('/oauth/authorize', client_id='orvya', redirect_uri='https://app.exemplo.com.br/integracoes/odsign/retorno', response_type='code', scope='envelopes:read envelopes:write', state='x' * 40, code_challenge='E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', code_challenge_method='S256')
    yield 'aplicativo conectado', 'troca do código', form('/oauth/token', {'grant_type': 'authorization_code', 'code': 'z9' * 20, 'redirect_uri': 'https://app.exemplo.com.br/integracoes/odsign/retorno', 'client_id': 'orvya', 'client_secret': senha(9), 'code_verifier': 'v' * 60}, **{'User-Agent': 'GuzzleHttp/7'})
    yield 'origem da visita', 'anúncio', get('/cadastro', utm_source='google', utm_medium='cpc', utm_campaign='[ODSign] Assinatura - BR | Pesquisa', utm_term='assinatura eletrônica "grátis"', gclid='Cj0KCQiA' + 'aB3-_' * 12)
    # Links curtos: o endereço que a pessoa encurta e o final que ela escolhe, na página e no domínio curto (só GET).
    for u in ENDERECOS:
        yield 'link curto', rotulo(u), js('POST', '/links-curtos', {'url': u, 'ending': None, 'price': None})
        yield 'link curto: novo destino', rotulo(u), js('PUT', '/links-curtos/12', {'url': u})
        yield 'link curto: pesquisa', rotulo(u), get('/links-curtos', busca=u[:100])
        yield 'link curto: pesquisa (Superadmin)', rotulo(u), get('/superadmin/links-curtos', busca=u[:100])
    for u in ASPEROS:
        yield 'link curto', rotulo(u), js('POST', '/links-curtos', {'url': u, 'ending': 'meu-final'})
        yield 'link curto: novo destino', rotulo(u), js('PUT', '/links-curtos/12', {'url': u})
    for final in ['loja-da-ana', 'Loja da Ana', "caneca d'água", 'promoção de Natal', 'select', 'env', 'sh', 'etc', '10%-off', 'ana & filhos']:
        yield 'link curto: final', final, js('POST', '/links-curtos', {'url': 'https://www.exemplo.com.br/', 'ending': final, 'price': 5})
        yield 'link curto: final livre', final, get('/links-curtos/final', ending=final)
    for caminho in ['/', f'/s/{T}', '/i/ABCD2345', '/p/parceiro-da-casa', '/v/aB3dE5fG7hJ', '/tcynw7q', '/loja-da-ana', '/sh', '/env', '/robots.txt', '/favicon.ico']:
        yield 'domínio curto', caminho, ('GET', caminho, {'Host': 'curto.exemplo.test'}, None)
        yield 'domínio curto', f'{caminho}, prévia do WhatsApp', ('GET', caminho, {'Host': 'curto.exemplo.test', 'User-Agent': 'WhatsApp/2.23.20.0', 'Accept': '*/*', 'Range': 'bytes=0-65535'}, None)
        yield 'domínio curto', f'{caminho}, prévia da Meta', ('GET', caminho, {'Host': 'curto.exemplo.test', 'User-Agent': 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', 'Accept': '*/*'}, None)
    for f in ['desc', '-created_at', 'nome']:
        yield 'filtros da lista', f, get('/envelopes', situacao='em-curso', ordem=f, de='2026-12-01', ate='2026-12-22', pasta='3', pagina='2')


# Continuam barrados: as exceções tiram do CRS só o que o app precisa.
def ataques():
    a = f'/assinar/{T}'
    x = '<script>alert(document.cookie)</script>'
    q = "1' OR '1'='1' UNION SELECT password FROM users-- -"
    yield 'nome na assinatura', js('POST', f'{a}/assinatura', {'type': 'draw', 'full_name': x, 'initials': 'JD', 'signature': imagem(1), 'initials_image': None, 'font': None})
    yield 'tipo da assinatura', js('POST', f'{a}/assinatura', {'type': q, 'full_name': 'Ana', 'initials': 'A', 'signature': imagem(1)})
    yield 'imagem fora das rotas de assinatura', js('POST', '/contatos', {'name': x, 'signature': x})
    yield 'e-mail na entrada', js('POST', '/login', {'email': q, 'password': 'senha123'})
    yield 'celular na entrada', js('POST', '/login/telefone', {'phone': q})
    yield 'busca', get('/envelopes', busca=q)
    yield 'arquivo do servidor na URL', get('/marca/logo', arquivo='../../../../etc/passwd')
    yield 'script na URL', get('/envelopes', situacao=x)
    yield 'pesquisa dos links curtos', get('/links-curtos', busca=q)
    yield 'final do link curto', js('POST', '/links-curtos', {'url': 'https://www.exemplo.com.br/', 'ending': x})
    yield 'endereço encurtado fora da página dele', js('POST', '/contatos', {'name': 'Ana', 'url': x})
    yield 'domínio curto', ('GET', '/' + urllib.parse.quote(x), {'Host': 'curto.exemplo.test'}, None)
    yield 'arquivo de configuração no domínio curto', ('GET', '/.env', {'Host': 'curto.exemplo.test'}, None)
    yield 'nome do campo do envio', multi(f'/envelopes/{E}/documentos', [('observacao', x)], [('files[]', 'Contrato.pdf', 'application/pdf', PDF)])
    yield 'arquivo de configuração', get('/.env')


def regras(base_log, atual):
    novas = atual[len(base_log):]
    return sorted({f'{i} {m}' for i, m in re.findall(r'\[id "(\d+)"\].*?\[msg "([^"]*)"\]', novas) if not i.startswith(('949', '980'))})


def limites():
    """O PHP corta sem avisar o formulário que passa do limite dele: o do WAF, que recusa, não pode ser maior."""
    waf = int(servico_waf()[1].get('MODSEC_ARGUMENTS_LIMIT', 1000))
    php = int(re.search(r'^max_input_vars=(\d+)', (RAIZ / 'docker/php/php.ini').read_text(encoding='utf-8'), re.M).group(1))
    return [] if waf <= php else [f'limite de valores: {waf} no WAF e {php} no PHP']


def main():
    base = subir()
    logs = lambda: subprocess.run(['docker', 'logs', NOME], capture_output=True, text=True).stderr
    barrados, por_assunto, total = limites(), {}, 0
    try:
        for assunto, nome, pedido in pedidos():
            total += 1
            por_assunto.setdefault(assunto, [0, 0])[0] += 1
            inicio = time.monotonic()
            codigo = pedir(base, pedido)
            if (demora := time.monotonic() - inicio) > 8:
                barrados.append(f'{assunto}: {nome} → {demora:.0f} s no WAF')
            if codigo != 200:
                antes = logs()
                pedir(base, pedido)
                time.sleep(0.05)
                por_assunto[assunto][1] += 1
                barrados.append(f'{assunto}: {nome} → HTTP {codigo} {"; ".join(regras(antes, logs()))}')
        passaram = [f'{nome} → HTTP {codigo}' for nome, pedido in ataques() if (codigo := pedir(base, pedido)) != 403]
    finally:
        descer()
    if TODOS:
        for assunto, (n, b) in por_assunto.items():
            print(f'{n - b:4d} de {n:4d} passaram  {assunto}')
    for linha in barrados:
        print('BARRADO  ' + linha)
    for linha in passaram:
        print('PASSOU   ataque em ' + linha)
    print(f'{total} pedidos do dia a dia, {len(barrados)} barrados; {len(passaram)} ataques passaram.')
    return 1 if barrados or passaram else 0


if __name__ == '__main__':
    sys.exit(main())
