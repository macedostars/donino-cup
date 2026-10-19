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
 * para o mesmo .exe servir em qualquer pasta. */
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
static void conteudo(const char *nome, char *buf, int n) {
  char p[MAX_PATH]; snprintf(p, sizeof p, "%s%s", dir_estado, nome);
  buf[0] = 0; FILE *f = fopen(p, "rb"); if (!f) return;
  int k = (int)fread(buf, 1, n - 1, f); buf[k] = 0; fclose(f);
  while (k > 0 && (buf[k-1] == '\n' || buf[k-1] == '\r')) buf[--k] = 0;
}
static void registra(void) {
  char cwd[MAX_PATH]; GetCurrentDirectoryA(sizeof cwd, cwd);
  FILE *f = fopen(arq_log, "a");
  if (f) { fprintf(f, "%s %s | pasta=%s\n", papel, args, cwd); fclose(f); }
}

int main(int argc, char **argv) {
  caminhos();
  const char *b = strrchr(argv[0], '\\'); b = b ? b + 1 : argv[0];
  snprintf(papel, sizeof papel, "%s", b);
  for (char *c = papel; *c; c++) *c = (char)tolower((unsigned char)*c);
  char *ponto = strstr(papel, ".exe"); if (ponto) *ponto = 0;
  args[0] = 0;
  for (int i = 1; i < argc; i++) { if (i > 1) strcat(args, " "); strncat(args, argv[i], sizeof args - strlen(args) - 2); }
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
    if (!strcmp(url, "http://localhost:3000/") && existe("jogos")) strcpy(cod, "200");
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
  if (!strcmp(papel, "timeout")) { Sleep(20); return 0; }
  if (!strcmp(papel, "choice")) {
    for (int i = 1; i < argc - 1; i++) if (!_stricmp(argv[i], "/M")) fputs(argv[i + 1], stdout);
    char r[8]; conteudo("resposta_choice", r, sizeof r); printf("%s\n", r[0] ? r : "S");
    if (r[0] == 'X') return atoi(r + 1);   /* X0 = Ctrl+C, X255 = erro do choice */
    return (r[0] == 'N' || r[0] == 'n') ? 2 : 1;
  }
  return 0;
}
