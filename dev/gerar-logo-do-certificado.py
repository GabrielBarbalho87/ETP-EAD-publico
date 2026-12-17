# ============================================================
# gerar-logo-do-certificado.py — roda UMA vez, aqui na máquina.
#
# O servidor da escola pode não ter a extensão de imagem do PHP
# (GD), então o PDF do certificado não lê PNG na hora: ele usa a
# logo JÁ PREPARADA, em cores cruas + transparência, guardada em
# backend/lib/certificado/logo-etp.json (o formato que o
# PdfSimples::imagem() espera).
#
# Rodar de novo só se a logo mudar:
#   python dev/gerar-logo-do-certificado.py
# ============================================================
import base64, json, os, zlib
from PIL import Image

AQUI = os.path.dirname(os.path.abspath(__file__))
ORIGEM = os.path.join(AQUI, '..', 'frontend', 'src', 'assets', 'logo-etp.png')
DESTINO = os.path.join(AQUI, '..', 'backend', 'lib', 'certificado', 'logo-etp.json')

im = Image.open(ORIGEM).convert('RGBA')
largura = 700   # sobra resolução para ~50 mm impressos
im = im.resize((largura, round(im.height * largura / im.width)), Image.LANCZOS)

rgb = im.convert('RGB').tobytes()
alfa = im.getchannel('A').tobytes()

os.makedirs(os.path.dirname(DESTINO), exist_ok=True)
with open(DESTINO, 'w', encoding='utf-8') as f:
    json.dump({
        'largura': im.width,
        'altura': im.height,
        'rgb': base64.b64encode(zlib.compress(rgb, 9)).decode('ascii'),
        'alfa': base64.b64encode(zlib.compress(alfa, 9)).decode('ascii'),
    }, f)

print('ok', im.size, os.path.getsize(DESTINO), 'bytes')
