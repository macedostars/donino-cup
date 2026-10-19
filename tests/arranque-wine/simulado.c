/* Simulado unico da bancada Wine do ferramentas/subir-ecossistema.bat.
 *
 * Um .exe de Windows de verdade, e nao um script: o Wine nao repassa o
 * codigo de saida de um programa Linux nem aplica nele o ">nul", e o .bat
 * decide tudo por codigo de saida. Compilado uma vez e copiado com cada
 * nome; o nome decide o papel: docker, curl, npm, ngrok, "Docker Desktop",
 * where, timeout, choice.
 *
 * O estado do "mundo" (motor ligado, site de pe, tunel aberto...) vive em
 * arquivos na pasta ESTADO; cada chamada fica registrada em LOG, com os
 * argumentos e a pasta de onde veio. No Wine, ESTADO e LOG chegam por
 * caminhos.h, que o teste gera antes de compilar; no Windows de verdade
 * (tests/arranque-windows), pelas variaveis SIMULADO_ESTADO e SIMULADO_LOG,
 * para o mesmo .exe servir em qualquer pasta. Com SIMULADO_LINHA, cada
 * chamada tambem anota a hora e a linha de comando crua que recebeu: e a
 * linha do tempo que a bancada do Windows mostra quando algo falha, e o
 * que mostra o que o "start" do cmd entrega ao programa.
 *
 * "timeout /t N" dorme N decimos de segundo: a bancada anda dez vezes mais
 * rapido que o PC, e uma janela que demore a abrir ainda cabe nas esperas
 * do .bat. */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <ctype.h>
#include <windows.h>
#if defined(__has_include)
#  if __has_include("caminhos.h")
#    include "caminhos.h"
#  endif
#endif
#ifndef ESTADO
#  define ESTADO ""
#endif
#ifndef LOG
#  define LOG ""
#endif

static char papel[MAX_PATH];
static char args[8192];
static char dir_estado[MAX_PATH], arq_log[MAX_PATH];

static void caminhos(void) {
  const char *e = getenv("SIMULADO_ESTADO"), *l = getenv("SIMULADO_LOG");
  snprintf(dir_estado, sizeof dir_estado, "%s", (e && *e) ? e : ESTADO);
  size_t n = strlen(dir_estado);
  if (n && dir_estado[n - 1] != '\\' && n + 1 < sizeof dir_estado) { dir_estado[n] = '\\'; dir_estado[n + 1] = 0; }
  snprintf(arq_log, sizeof arq_log, "%s", (l && *l) ? l : LOG);
}

static int existe(const char *nome) {
  char p[MAX_PATH]; snprintf(p, sizeof p, "%s%s", dir_estado, nome);
  return GetFileAttributesA(p) != INVALID_FILE_ATTRIBUTES;
}
static void marca(const char *nome) {
  char p[MAX_PATH]; snprintf(p, sizeof p, "%s%s", dir_estado, nome);
  FILE *f = fopen(p, "w"); if (f) fclose(f);
}
static void conteudo(const char *nome, char *buf, int n);
/* Soma 1 no contador NOME e devolve o total. */
static int conta(const char *nome) {
  char buf[32], p[MAX_PATH];
  conteudo(nome, buf, sizeof buf);
  int n = atoi(buf) + 1;
  snprintf(p, sizeof p, "%s%s", dir_estado, nome);
  FILE *f = fopen(p, "w"); if (f) { fprintf(f, "%d", n); fclose(f); }
  return n;
}
static void conteudo(const char *nome, char *buf, int n) {
  char p[MAX_PATH]; snprintf(p, sizeof p, "%s%s", dir_estado, nome);
  buf[0] = 0; FILE *f = fopen(p, "rb"); if (!f) return;
  int k = (int)fread(buf, 1, n - 1, f); buf[k] = 0; fclose(f);
  while (k > 0 && (buf[k-1] == '\n' || buf[k-1] == '\r')) buf[--k] = 0;
}
/* Acrescenta a linha inteira num WriteFile so. Aberto com FILE_APPEND_DATA,
 * o Windows poe cada escrita no fim do arquivo na hora de escrever. O fopen
 * "a" da biblioteca do C busca o fim e so depois escreve: quando o Docker
 * Desktop ou uma janela do "start" escreve junto com a janela principal,
 * uma linha pode cair em cima da outra e a chamada sumir do LOG. */
static void anexa(const char *arquivo, const char *texto) {
  if (!arquivo[0]) return;
  for (int tentativa = 0; tentativa < 50; tentativa++) {
    HANDLE h = CreateFileA(arquivo, FILE_APPEND_DATA, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE,
                           NULL, OPEN_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
    if (h != INVALID_HANDLE_VALUE) {
      DWORD escrito; WriteFile(h, texto, (DWORD)strlen(texto), &escrito, NULL); CloseHandle(h); return;
    }
    if (GetLastError() != ERROR_SHARING_VIOLATION) return;
    Sleep(10);
  }
}
static void registra(void) {
  char cwd[MAX_PATH], linha[sizeof args + 2 * MAX_PATH];
  GetCurrentDirectoryA(sizeof cwd, cwd);
  snprintf(linha, sizeof linha, "%s %s | pasta=%s\r\n", papel, args, cwd);
  anexa(arq_log, linha);
  const char *l = getenv("SIMULADO_LINHA");
  if (l && *l) {
    SYSTEMTIME t; GetLocalTime(&t);
    snprintf(linha, sizeof linha, "%02d:%02d:%02d.%03d %s: %s\r\n",
             t.wHour, t.wMinute, t.wSecond, t.wMilliseconds, papel, GetCommandLineA());
    anexa(l, linha);
  }
}

/* O nome do programa, em minusculas e sem o .exe: "Docker Desktop". */
static void nome_sem_exe(const char *caminho, char *saida, size_t n) {
  const char *b = caminho;
  for (const char *c = caminho; *c; c++) if (*c == '\\' || *c == '/') b = c + 1;
  snprintf(saida, n, "%s", b);
  for (char *c = saida; *c; c++) *c = (char)tolower((unsigned char)*c);
  size_t k = strlen(saida);
  if (k > 4 && !strcmp(saida + k - 4, ".exe")) saida[k - 4] = 0;
}

int main(int argc, char **argv) {
  caminhos();
  /* O papel sai do nome do proprio .exe, e nao do argv[0]: o argv[0] e so o
   * comeco da linha de comando, e um caminho com espaco que chegue sem aspas
   * vira dois argv, "...\Docker" e "Desktop.exe". Os pedacos do caminho
   * tambem nao entram como argumento. */
  char modulo[MAX_PATH], pedaco[sizeof args];
  DWORD m = GetModuleFileNameA(NULL, modulo, sizeof modulo);
  if (!m || m >= sizeof modulo) snprintf(modulo, sizeof modulo, "%s", argv[0]);
  nome_sem_exe(modulo, papel, sizeof papel);
  int primeiro = 1;
  args[0] = 0;
  for (int i = 0; i < argc; i++) {
    if (i) strncat(args, " ", sizeof args - strlen(args) - 1);
    strncat(args, argv[i], sizeof args - strlen(args) - 1);
    nome_sem_exe(args, pedaco, sizeof pedaco);
    if (!strcmp(pedaco, papel)) { primeiro = i + 1; break; }
  }
  args[0] = 0;
  for (int i = primeiro; i < argc; i++) { if (i > primeiro) strcat(args, " "); strncat(args, argv[i], sizeof args - strlen(args) - 2); }
  registra();

  if (!strcmp(papel, "docker")) {
    if (argc > 1 && !strcmp(argv[1], "info")) {
      if (existe("motor")) { puts("Server Version: 27"); return 0; }
      fputs("failed to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine\n", stderr); return 1;
    }
    if (strstr(args, "compose config --volumes")) { if (existe("volume")) puts("dados_mysql"); return 0; }
    if (strstr(args, "compose ps -a --format")) { char buf[4096]; conteudo("ps", buf, sizeof buf); if (buf[0]) puts(buf); return 0; }
    if (strstr(args, "compose ps")) { puts("NAME  IMAGE  SERVICE  STATUS   (tabela do compose)"); return 0; }
    if (strstr(args, "compose down")) { puts(" Container derrubado"); return 0; }
    if (strstr(args, "compose up")) {
      if (existe("compose_falha_sempre") || (existe("compose_falha_build") && strstr(args, "--build"))) {
        fputs("failed to solve: build falhou\n", stderr); return 1;
      }
      marca("site"); puts(" Container polaris-app  Started"); return 0;
    }
    return 0;
  }
  if (!strcmp(papel, "curl")) {
    const char *url = argv[argc - 1]; char cod[16] = "000";
    if (!strcmp(url, "http://127.0.0.1:4040/api/tunnels")) {
      if (!existe("tunel")) return 7;
      const char *json = "{\"tunnels\":[{\"public_url\":\"https://exemplo.invalid\"}]}";
      const char *saida = NULL;
      for (int i = 1; i < argc - 1; i++) if (!strcmp(argv[i], "-o")) saida = argv[i + 1];
      if (saida && _stricmp(saida, "nul")) { FILE *f = fopen(saida, "w"); if (f) { fputs(json, f); fclose(f); } }
      else puts(json);
      return 0;
    }
    if (!strcmp(url, "http://localhost/") && existe("site")) strcpy(cod, existe("site_500") ? "500" : "200");
    if (!strcmp(url, "http://localhost:3000/")) {
      /* jogos_lentos: o servidor de jogos so atende a partir do 4o pedido,
       * como um Node que leva uns segundos para subir depois que a janela
       * abre. Conta pedidos, e nao tempo, para o cenario nao depender da
       * pressa da maquina. */
      if (existe("jogos_lentos")) { if (conta("pedidos_3000") >= 4) strcpy(cod, "200"); }
      else if (existe("jogos")) strcpy(cod, "200");
    }
    if (!strcmp(url, "http://localhost:2785/") && existe("openwa")) strcpy(cod, "200");
    if (!strcmp(url, "http://localhost:2785/api/chamadas/pessoas") && existe("openwa")) {
      conteudo("codigo_chamadas", cod, sizeof cod); if (!cod[0]) strcpy(cod, "401");
    }
    fputs(cod, stdout);
    return strcmp(cod, "000") ? 0 : 7;
  }
  if (!strcmp(papel, "npm")) {
    if (strstr(args, "run dev")) marca("jogos");
    else if (!strcmp(args, "start")) marca("openwa");
    else if (!strcmp(args, "install")) CreateDirectoryA("node_modules", NULL);
    return 0;
  }
  if (!strcmp(papel, "ngrok")) { marca("tunel"); return 0; }
  if (!strcmp(papel, "docker desktop")) { if (!existe("motor_nao_liga")) marca("motor"); return 0; }
  if (!strcmp(papel, "where")) { char n[64]; snprintf(n, sizeof n, "sem_%s", argc > 1 ? argv[1] : ""); return existe(n) ? 1 : 0; }
  if (!strcmp(papel, "timeout")) {
    int s = 0;
    for (int i = 1; i < argc - 1; i++) if (!_stricmp(argv[i], "/t")) s = atoi(argv[i + 1]);
    Sleep(s > 0 ? (DWORD)s * 100 : 20);
    return 0;
  }
  if (!strcmp(papel, "choice")) {
    for (int i = 1; i < argc - 1; i++) if (!_stricmp(argv[i], "/M")) fputs(argv[i + 1], stdout);
    char r[8]; conteudo("resposta_choice", r, sizeof r); printf("%s\n", r[0] ? r : "S");
    if (r[0] == 'X') return atoi(r + 1);   /* X0 = Ctrl+C, X255 = erro do choice */
    return (r[0] == 'N' || r[0] == 'n') ? 2 : 1;
  }
  return 0;
}
