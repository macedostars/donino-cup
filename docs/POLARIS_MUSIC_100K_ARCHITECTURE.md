# Polaris Music — Arquitetura de Escala (100k -> 1M) & Provedores B2B
**Ordem Executiva Master Nº 20** | **Branch:** `feat/polaris-music-radio`

## 1. Reclassificação de Direitos das Fontes Atuais
| Fonte | Reprodução Integral | Uso Comercial Verificado | Observação |
|---|---|---|---|
| **Acervo Macedo Stars** (`indie`) | Sim | Somente com contrato/termo assinado | `commercial_verified` depende de verificação documental. |
| **Audius** | Sim (não comercial) | **Não presumido** | Requer permissão explícita por faixa/contrato. |
| **Internet Archive (CC/PD)** | Sim | **Não presumido** | Cada gravação e composição exige verificação individual da licença. |
| **iTunes Search API** | Não (30s) | Não (somente descoberta) | Excluída da contagem de faixas completas. |
| **Jamendo Licensing** | Sim | Somente com contrato Jamendo Licensing | Requer `JAMENDO_CLIENT_ID` e licença comercial ativa. |

## 2. Provedores B2B para Escala (50k+ Licenciadas / 1M+ Catálogo)
| Provedor | Volume | Territórios | Modelo de Licenciamento | Custos / Royalties | Integração Técnica |
|---|---|---|---|---|---|
| **7digital** | 80M+ faixas | Global (por território) | B2B White-label + acordos com gravadoras | Setup + mínimo mensal + royalty/stream | REST API + OAuth + CDN HLS/MP3 + ISRC |
| **Tuned Global** | 60M+ faixas | Global (configurável) | Plataforma B2B turnkey + gestão de royalties | Mensalidade plataforma + royalties | REST API + SDKs + relatórios DDEX |
| **Jamendo Licensing API** | 600k+ faixas | Global | Licença comercial direta (royalty-free / B2B) | Contrato comercial / por uso | REST API v3 (`prourl` / licença verificada) |
| **Distribuidoras / Selos Diretos (DDEX)** | Variável (10k–500k+) | Brasil / Global | Contrato direto de distribuição e repasse | Revenue share negociado | Ingestão DDEX ERN + ISRC + banco indexado |

*(Nenhum serviço pago foi contratado; a contratação depende de autorização expressa da Macedo Stars.)*

## 3. Arquitetura para 100k–1M de Faixas
- **Armazenamento:** Migrar `catalog_index.json` para **MySQL 5.7/8.0** (já disponível na HostGator) com índices em `isrc`, `normalized_signature`, `category`, `rights_status` e `FULLTEXT(title, artist, album)`.
- **Deduplicação Avançada:** Chave primária por `ISRC` (quando disponível) + chave secundária por `mb_strtolower(title|artist)`.
- **Paginação e Cache:** Cursor/offset SQL (`LIMIT 24`) no servidor, nunca carregando 100 mil registros no navegador.
