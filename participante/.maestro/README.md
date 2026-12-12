# Testes mobile do app do participante (Maestro)

Guia completo: preparar o ambiente (WSL2/Linux), gerar o APK e rodar os flows.
Pacote testado: `br.com.osertaotech.participante` (tenant `sertaotech`).

Os flows são YAML; o app é achado pelos textos visíveis (árvore de Semantics do Flutter),
então não há ids no código Dart. Se um tenant sobrepuser um texto de `lib/nucleo/textos.dart`,
o flow tem de acompanhar.

| Flow | Tag | O que cobre | Backend |
|---|---|---|---|
| `01_abertura.yaml` | `smoke` | abre o app e vê a entrada do tenant | não |
| `02_email_invalido.yaml` | `smoke` | e-mail inválido mostra o erro | não |
| `03_pedir_codigo.yaml` | `backend` | e-mail desconhecido válido leva à tela do código (a API responde 202 igual) | sim |
| `04_entrar_e_sair.yaml` | `backend` | entra com `${EMAIL}`/`${CODIGO}`, vê "Meus certificados", sai | sim |

O 04 não cobre os itens da lista nem o caso vazio.

## 1. Instalar (uma vez)

### Java 17+
```
sudo apt install -y openjdk-17-jdk
java -version
```

### unzip de verdade
O instalador do Maestro roda `unzip -qt`. Um substituto em Python no `~/.local/bin/unzip`
não aceita `-t` e quebra a instalação ("Downloaded zip archive is corrupt").
```
sudo apt install -y unzip
hash -r && which unzip      # deve ser /usr/bin/unzip
```
Se `which` ainda apontar para `~/.local/bin/unzip`, renomeie o substituto (`mv ~/.local/bin/unzip ~/.local/bin/unzip.shim`).

### Maestro
```
curl -fsSL "https://get.maestro.mobile.dev" | bash
export PATH="$PATH:$HOME/.maestro/bin"      # ponha no ~/.zshrc
maestro --version                            # testado com 2.13.0
```

### Android SDK próprio (sem sudo)
O SDK do apt (`/usr/lib/android-sdk`) só traz o `adb` e não tem `sdkmanager`.
Use um SDK na home, com as cmdline-tools oficiais do Google:
```
mkdir -p ~/Android/Sdk/cmdline-tools
curl -fsSL -o /tmp/cmdtools.zip https://dl.google.com/android/repository/commandlinetools-linux-11076708_latest.zip
unzip -q /tmp/cmdtools.zip -d /tmp/cmdtools
mv /tmp/cmdtools/cmdline-tools ~/Android/Sdk/cmdline-tools/latest

yes | ~/Android/Sdk/cmdline-tools/latest/bin/sdkmanager --sdk_root=$HOME/Android/Sdk --licenses
flutter config --android-sdk ~/Android/Sdk
```
Aceitar as licenças é uma decisão de quem instala. Depois disso o Gradle baixa sozinho
platform, NDK, CMake e build-tools que faltarem em `~/Android/Sdk`.

## 2. Gerar e instalar o app

Sempre pelo script, que grava o `android/tenant.properties` do tenant antes de buildar:
```
cd participante
./tool/build.sh sertaotech apk --debug
```
O primeiro build baixa componentes e leva ~6 min. O APK sai em
`build/app/outputs/flutter-apk/app-debug.apk`.

Ajustes que o build precisou (já feitos em `android/app/build.gradle.kts`, com o AGP 9):
- `import java.util.Properties`: com o AGP novo, `java` é a extensão do Gradle e `java.util` não resolve.
- `buildFeatures { resValues = true }`: o AGP 9 desliga `resValue` por padrão, e o nome do app vem do tenant por `resValue`.

## 3. Ter um dispositivo

O Maestro precisa de um aparelho visível no `adb` (`adb devices`). Duas opções:

- **Celular por USB:** ative a depuração USB. No WSL2 o USB não passa direto; use `usbipd-win`
  ou rode o `adb` no Windows e conecte o do WSL a ele (abaixo).
- **Emulador no Windows (AVD do Android Studio):** emulador dentro do WSL2 costuma ser inviável (exige KVM).

Ponte do `adb` do WSL para o do Windows (com o emulador ou aparelho já ligado):
```
# no Windows (PowerShell): adb kill-server; adb -a nodaemon server start
# no WSL:
adb kill-server
export ADB_SERVER_SOCKET=tcp:<IP-do-Windows>:5037     # IP: ip route show | awk '/default/ {print $3}'
adb devices
```
Se o Maestro não achar o aparelho, passe o host: `maestro --host <IP-do-Windows> test ...`.
Referência: https://docs.maestro.dev/getting-started/installing-maestro/windows

Sem dispositivo o Maestro falha com "You have 0 devices connected".

## 4. Rodar os flows

```
cd participante
adb install -r build/app/outputs/flutter-apk/app-debug.apk

# sem backend
maestro test --include-tags=smoke .maestro

# com backend: API rodando e um código de 6 dígitos (vale 10 min) pedido para o mesmo e-mail
maestro test --include-tags=backend -e EMAIL=a@b.com -e CODIGO=123456 .maestro
```
Sem `--include-tags`, o 04 falha se faltarem `EMAIL` e `CODIGO`. Para pegar o código em
desenvolvimento, abra o Mailpit (o e-mail do código chega lá).

O app fala com a API do tenant definida em `tenants/sertaotech/tenant.json` e envia
`X-Tenant: sertaotech` em toda chamada `/api/app/*`.

## 5. CI

O `.github/workflows/participante.yml` não roda o Maestro. Para rodar lá seria um job à parte
(não no job `qualidade`) com emulador Android (por exemplo `reactivecircus/android-emulator-runner`)
executando `maestro test --include-tags=smoke participante/.maestro`.
