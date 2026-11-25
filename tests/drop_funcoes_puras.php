<?php
// Funções puras do dropshipping (preço, CPF, endereço, feed), sem banco. Chamado por tests/growth/teste_dropshipping.py:
// imprime "nome=ok" ou "nome=FALHA ..." por linha.
declare(strict_types=1);
$raiz = getenv('DROP_RAIZ') ?: dirname(__DIR__);
require_once $raiz . '/growth/nucleo.php';
require_once $raiz . '/growth/dropshipping.php';
function c(string $nome, bool $ok, $det = ''): void { echo $nome, '=', $ok ? 'ok' : 'FALHA ' . json_encode($det, JSON_UNESCAPED_UNICODE), "\n"; }

c('preço sugerido termina em ,90 e cobre 2,2×', cg_drop_preco_sugerido(400, 200) === 1390 && cg_drop_preco_sugerido(1000, 0) === 2290, [cg_drop_preco_sugerido(400, 200), cg_drop_preco_sugerido(1000, 0)]);
c('preço sugerido com centavos acima de 90 sobe um dólar', cg_drop_preco_sugerido(455, 0) === 1090, cg_drop_preco_sugerido(455, 0));
c('margem nunca abaixo do mínimo', (function () { for ($c = 1; $c < 5000; $c += 37) for ($f = 0; $f < 900; $f += 151) if (cg_drop_preco_sugerido($c, $f) * 10 < ($c + $f) * 22) return false; return true; })());
c('margem mínima com piso 1,5×', cg_drop_margem_min() === 2.2);
c('CPF válido', cg_drop_cpf_valido('52998224725'));
c('CPF com dígito errado e repetido', !cg_drop_cpf_valido('52998224724') && !cg_drop_cpf_valido('11111111111') && !cg_drop_cpf_valido('123'));
$e = cg_drop_validar_entrega(['nome' => 'Ana', 'cpf' => '529.982.247-25', 'telefone' => '(21) 3333-4444', 'cep' => '20040-020', 'logradouro' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'cidade' => 'Rio', 'uf' => 'rj']);
c('endereço normalizado', $e['cpf'] === '52998224725' && $e['cep'] === '20040020' && $e['telefone'] === '2133334444' && $e['uf'] === 'RJ' && $e['complemento'] === null, $e);
foreach (['cep' => '123', 'telefone' => '123', 'uf' => 'ZZ'] as $k => $v) {
    try { cg_drop_validar_entrega(['nome' => 'A', 'cpf' => '52998224725', 'telefone' => '21333344444', 'cep' => '20040020', 'logradouro' => 'R', 'numero' => '1', 'bairro' => 'B', 'cidade' => 'C', 'uf' => 'SP', $k => $v]); c("endereço recusa $k inválido", false); }
    catch (CgErro $x) { c("endereço recusa $k inválido", true); }
}
c('preço do feed em reais vira dólar pela cotação', cg_drop_feed_preco('51.00 BRL') === 1000 && cg_drop_feed_preco('12.50 USD') === 1250, [cg_drop_feed_preco('51.00 BRL'), cg_drop_feed_preco('12.50 USD')]);
$xml = '<?xml version="1.0"?><rss xmlns:g="http://base.google.com/ns/1.0"><channel>'
     . '<item><g:id>A1</g:id><g:item_group_id>A</g:item_group_id><g:title>Garrafa</g:title><g:price>51.00 BRL</g:price><g:availability>in stock</g:availability><g:image_link>https://x.test/a.jpg</g:image_link><g:color>Azul</g:color></item>'
     . '<item><g:id>A2</g:id><g:item_group_id>A</g:item_group_id><g:title>Garrafa</g:title><g:price>61.20 BRL</g:price><g:availability>out of stock</g:availability><g:image_link>https://x.test/b.jpg</g:image_link><g:color>Rosa</g:color></item>'
     . '</channel></rss>';
$it = cg_drop_feed_itens($xml, 'xml_feed');
c('feed Google Merchant: itens, grupo e variação', count($it) === 2 && $it[0]['grupo'] === 'A' && $it[1]['opcao'] === 'Rosa' && $it[1]['disponibilidade'] === 'out of stock', $it);
c('feed XML com entidade externa não lê arquivo', (function () {
    $mal = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss xmlns:g="http://base.google.com/ns/1.0"><channel><item><g:id>&x;</g:id></item></channel></rss>';
    try { $r = cg_drop_feed_itens($mal, 'xml_feed'); return !str_contains(json_encode($r), 'root:'); } catch (\Throwable $e) { return true; }
})());
c('feed JSON', count(cg_drop_feed_itens('{"produtos":[{"id":"1"},{"id":"2"}]}', 'json_feed')) === 2);
c('pontuação: mais demanda e estoque pontuam mais', cg_drop_pontuar(3000, 100, 5, true) > cg_drop_pontuar(100, 100, 5, true) && cg_drop_pontuar(1000, 400, 3, false) > cg_drop_pontuar(1000, 5, 3, false));
$d = cg_drop_cj_normalizar(['pid' => 'p', 'productNameEn' => 'X', 'productImageSet' => '["https://a.test/1.jpg"]', 'variants' => [
    ['vid' => 'v1', 'variantSellPrice' => '3.10', 'inventories' => [['countryCode' => 'CN', 'totalInventory' => 500], ['countryCode' => 'BR', 'totalInventory' => 7]]]]], 150, null, 0);
c('CJ: só o estoque do Brasil conta', $d['variantes'][0]['estoque'] === 7 && $d['variantes'][0]['custo_centavos'] === 310 && $d['imagens'] === ['https://a.test/1.jpg'], $d);
c('resumo: rodada cortada pelo tempo avisa que o resto vai pelo cron', str_contains(cg_drop_resumo_sinc(['candidatos' => 30, 'conferidos' => 5, 'gravados' => 4, 'inativos' => 1, 'erros' => 0, 'interrompido' => true]), 'próxima rodada do cron'));
c('resumo: busca que falhou mostra o erro da CJ', str_contains(cg_drop_resumo_sinc(['candidatos' => 0, 'conferidos' => 0, 'gravados' => 0, 'inativos' => 0, 'erros' => 0, 'buscas_falhas' => 3, 'erro_busca' => 'CJ: apiKey invalid (HTTP 200, código 1600100)']), 'a busca na CJ falhou: CJ: apiKey invalid'));
c('resumo: erro de produto mostra o motivo', str_contains(cg_drop_resumo_sinc(['candidatos' => 2, 'conferidos' => 2, 'gravados' => 1, 'inativos' => 0, 'erros' => 1, 'ultimo_erro' => 'CJ: limite (HTTP 429)']), '1 erro(s) (CJ: limite (HTTP 429))'));
$vgr = ['videoUrl' => 'https://download-only-api.cjdropshipping.com/v/a.mp4', 'isFree' => '1', 'isBuy' => false, 'videoState' => 'ON_STATE', 'videoSize' => '1000'];
c('vídeo: escolhe o gratuito da CJ', cg_drop_escolher_video([$vgr], 'https://developers.cjdropshipping.com/api2.0/v1') === $vgr);
c('vídeo: pago e não comprado fica fora', cg_drop_escolher_video([['isFree' => '0'] + $vgr], 'https://developers.cjdropshipping.com/api2.0/v1') === null);
c('vídeo: comprado entra', cg_drop_escolher_video([['isFree' => '0', 'isBuy' => true] + $vgr], 'https://developers.cjdropshipping.com/api2.0/v1') !== null);
c('vídeo: de outro site não é baixado', cg_drop_escolher_video([['videoUrl' => 'https://mal.example/x.mp4'] + $vgr, ['videoUrl' => 'http://download.cjdropshipping.com/x.mp4'] + $vgr, ['videoUrl' => 'https://cjdropshipping.com.mal.example/x.mp4'] + $vgr], 'https://developers.cjdropshipping.com/api2.0/v1') === null);
c('vídeo: desligado na CJ ou grande demais fica fora', cg_drop_escolher_video([['videoState' => 'OFF_STATE'] + $vgr, ['videoSize' => (string) (31 * 1048576)] + $vgr], 'https://developers.cjdropshipping.com/api2.0/v1') === null);
