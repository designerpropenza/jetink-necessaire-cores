# Necessaire C.O.R.E.S Jetink — Página de Antecipação VIP

Landing page de alta conversão para captação antecipada de sublimadores interessados na ação promocional **Necessaire C.O.R.E.S Jetink** antes da chegada às revendas oficiais.

Desenvolvida com a metodologia **Anti-Slop Frontend** (`taste-skill`), alinhada 100% à identidade visual Jetink Special Liquids (fundo preto `#05080c`, acentos CMYK vibrantes, tipografia display condensada Bricolage Grotesque e Instrument Sans).

---

## 🚀 Estrutura da Página (4 Dobras)

1. **Dobra 1 (Hero):**
   - Selo *"EM BREVE NAS REVENDAS"* com efeito pulsante.
   - Título e subtítulo orientados à urgência (*"enquanto durarem os estoques"*).
   - Composição visual de alto impacto: Necessaire C.O.R.E.S + os 4 frascos de tinta + foto recortada da Diretora Taissa Ayala.
   - CTA *"Quero ser avisado primeiro"* com microcopy.

2. **Dobra 2 (O que está chegando):**
   - 3 Cards empilhados:
     - Card 01: Kit de tintas Jetink (Cyan, Magenta, Yellow e Black) com foto real dos frascos S14 Eagle.
     - Card 02: Necessaire C.O.R.E.S Jetink (Edição Especial).
     - Card 03: Aulas gravadas com a foto da aula presencial da Taissa Ayala.
   - Coluna lateral com o YouTube Shorts integrado (`https://youtube.com/shorts/D4nRhC1eVAg`).
   - Fechamento centralizado e CTA.

3. **Dobra 3 (Por que entrar na lista):**
   - 3 Passos explicativos com **Scroll Reveal sequencial** (Passo 1 -> Passo 2 -> Passo 3 ao rolar a página).
   - Faixa de destaque com aviso sobre a validade do estoque.
   - CTA centralizado *"Entrar na lista"*.

4. **Dobra 4 (Formulário em 2 Etapas):**
   - **Etapa 1:** Nome, E-mail, WhatsApp (com máscara automática de DDD e salvamento imediato contra abandono).
   - **Etapa 2:** Cidade, Estado (select com os 27 estados do Brasil), Revenda de costume, Tempo de uso (6 opções), Checkbox LGPD e Google reCAPTCHA.
   - **Confirmação In-place:** Sem redirecionamento, exibe mensagem de sucesso, WhatsApp cadastrado, região e botão direto para atendimento no WhatsApp `(21) 99715-2353`.
   - Pergunta rápida sanada em accordion recolhido.
   - Botão fixo no rodapé para dispositivos móveis após a saída do Hero.

---

## 📊 Rastreamento & Envio de Dados (CRM / Planilha)

### 1. Meta Pixel & Google Analytics 4
- **Meta Pixel:** Dispara `fbq('track', 'Contact')` ao concluir a etapa 1 e `fbq('track', 'Lead', {...})` ao enviar o formulário completo.
- **GA4:** Dispara `generate_lead` com parâmetros de estado, revenda e tempo de uso.
- **UTMs:** Captura automática de `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content` e `referrer`.

### 2. Integração com Google Sheets (Google Apps Script)
Para receber todos os leads direto em uma planilha Google em tempo real, crie um **Apps Script** no Google Sheets:
1. Abra uma nova planilha no Google Sheets com as colunas:
   `Data | Nome | Email | WhatsApp | Cidade | Estado | Revenda | Tempo de Uso | UTM Source | UTM Medium | UTM Campaign | Referrer`
2. Vá em **Extensões > Apps Script** e cole o código:
   ```javascript
   function doPost(e) {
     var sheet = SpreadsheetApp.getActiveSpreadsheet().getActiveSheet();
     var data = JSON.parse(e.postData.contents);
     sheet.appendRow([
       new Date(),
       data.nome || '',
       data.email || '',
       data.whatsapp || '',
       data.cidade || '',
       data.estado || '',
       data.revenda || '',
       data.tempo_uso || '',
       data.utm_source || '',
       data.utm_medium || '',
       data.utm_campaign || '',
       data.referrer || ''
     ]);
     return ContentService.createTextOutput(JSON.stringify({result: "success"})).setMimeType(ContentService.MimeType.JSON);
   }
   ```
3. Clique em **Implantar > Nova Implantação > Tipo: App da Web**.
   - Executar como: **Eu**
   - Quem tem acesso: **Qualquer pessoa**
4. Copie a **URL do App da Web** gerada e defina em `necessaire.js` na variável `WEBHOOK_URL` (ou declare `window.JETINK_WEBHOOK_URL = 'SUA_URL'` no `<head>`).

---

## 🛡️ Cloudflare Turnstile (Proteção Anti-bot de Alta Conversão)

O projeto está configurado com o Cloudflare Turnstile no Passo 2 do formulário.

- **Site Key (Pública - já integrada no HTML):**
  `0x4AAAAAAGZ-mo2wqioG9qdD`
- **Secret Key (Privada - para validação no backend/webhook):**
  `0x4AAAAAAGZ-mkMZDlJzJ3XQDtuuGIzBdVI`

### Validação no Backend (PHP / Hostinger ou Google Apps Script):
Envie um POST para `https://challenges.cloudflare.com/turnstile/v0/siteverify` com:
- `secret`: `0x4AAAAAAGZ-mkMZDlJzJ3XQDtuuGIzBdVI`
- `response`: token recebido no payload (`cf_turnstile_response`)

---

## 🌐 Deploy Automático via GitHub Actions (Hostinger FTP)

Este repositório inclui a GitHub Action `.github/workflows/deploy.yml` pré-configurada. Toda vez que você fizer um `git push` para a branch `main`, os arquivos serão enviados automaticamente para a sua hospedagem na Hostinger.

### Como ativar:
1. No seu repositório no GitHub, acesse **Settings > Secrets and variables > Actions > New repository secret**.
2. Adicione as 3 credenciais do seu FTP da Hostinger:
   - `FTP_SERVER`: IP do servidor ou host FTP (ex: `ftp.seudominio.com.br` ou o IP fornecido no hPanel da Hostinger).
   - `FTP_USERNAME`: Nome de usuário FTP da Hostinger (ex: `u123456789`).
   - `FTP_PASSWORD`: Senha da conta FTP.
   - *(Opcional)* `FTP_REMOTE_DIR`: Diretório raiz, caso queira enviar para uma subpasta (padrão é `public_html/`).
3. Assim que adicionar os segredos, basta fazer qualquer commit ou disparar manualmente em **Actions > Deploy to Hostinger via FTP > Run workflow**.
