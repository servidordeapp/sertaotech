# Rodar o CI do app localmente (act)

O [act](https://github.com/nektos/act) executa os workflows do GitHub Actions em containers
Docker na sua máquina, para testar a pipeline antes do push. Vale para
`.github/workflows/participante.yml` (jobs `qualidade` e `apk`).

## Instalar (uma vez)

Requisito: Docker funcionando (`docker ps`).

```
mkdir -p ~/.local/bin
curl -fsSL https://raw.githubusercontent.com/nektos/act/master/install.sh | bash -s -- -b ~/.local/bin
export PATH="$PATH:$HOME/.local/bin"      # ponha no ~/.zshrc
act --version                              # testado com 0.2.99
```

## Rodar

Sempre da raiz do repositório. O `-P` troca o runner padrão (imagem mínima, sem Node nem
ferramentas) pela imagem `catthehacker/ubuntu:act-latest`, que imita o `ubuntu-latest` do GitHub.

```
# Só valida o YAML e mostra a ordem dos jobs (segundos, sem Docker pesado)
act pull_request -W .github/workflows/participante.yml -n -P ubuntu-latest=catthehacker/ubuntu:act-latest

# Job qualidade: pub get, analyze, test e validação de todos os tenants
act pull_request -W .github/workflows/participante.yml -j qualidade \
  -P ubuntu-latest=catthehacker/ubuntu:act-latest --container-architecture linux/amd64

# Job apk: build do APK de debug (depende do qualidade; use --no-deps só se já rodou)
act pull_request -W .github/workflows/participante.yml -j apk \
  -P ubuntu-latest=catthehacker/ubuntu:act-latest --container-architecture linux/amd64

# Tudo, na ordem
act pull_request -W .github/workflows/participante.yml \
  -P ubuntu-latest=catthehacker/ubuntu:act-latest --container-architecture linux/amd64
```

Para não repetir `-P`, crie `~/.actrc` com:
```
-P ubuntu-latest=catthehacker/ubuntu:act-latest
--container-architecture linux/amd64
```

Tempos medidos aqui:
- `qualidade`: cerca de 3 min (o Flutter 3.50.1 é baixado no container, ~1,5 min).
- `apk`: mais longo, porque o Gradle baixa Android SDK, NDK e CMake dentro do container.
- O 1º uso ainda baixa a imagem do runner (alguns GB). Rodadas seguintes usam cache.

## Limites do act (diferenças do GitHub)

- O `paths:` do workflow é ignorado: o act roda o evento que você pedir.
- Cache (`actions/cache`, `cache: true`) funciona só dentro da sua máquina.
- `actions/upload-artifact@v4` precisa de um servidor de artefatos. Se o passo falhar só no
  upload, o build deu certo; use `--artifact-server-path /tmp/artefatos` para guardar o APK.
- Segredos não existem localmente. Quando houver job com segredo (keystore, Firebase), passe
  `-s NOME=valor` ou `--secret-file .secrets` (nunca commite esse arquivo).
- O Docker precisa de espaço: imagem + Flutter + Android SDK passam de 10 GB.
- Só o código do GitHub Actions é testado; permissões, branches protegidas e `needs` entre
  workflows diferentes só se validam no GitHub.

## Maestro no CI

O Maestro não roda no `act` (precisa de emulador Android com KVM). Ver
`participante/.maestro/README.md`, seção CI.
