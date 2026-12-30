# Desenvolvimento do módulo Frenet para OpenCart 4

Guia para quem altera o módulo. As instruções para o lojista ficam no [README](README.md).

## Compatibilidade

Um único pacote atende todas as versões do OpenCart 4, de **4.0.0.0 a 4.1.0.4**, em **PHP 8.0 a 8.5**. A tabela foi conferida no código de cada tag do [repositório do OpenCart](https://github.com/opencart/opencart).

| OpenCart 4 | PHP mínimo | PHP máximo | Twig | Separador de rota | Nome do frete no checkout |
| --- | --- | --- | --- | --- | --- |
| 4.0.0.0 | 8.0 | 8.1 | 3.3 | `\|` | `title` |
| 4.0.1.0 a 4.0.1.1 | 8.0 | 8.1 | 3.4 | `\|` | `title` |
| 4.0.2.0 a 4.0.2.3 | 8.0 | 8.3 | 3.4 | `.` (aceita `\|`) | `name` |
| 4.1.0.0 a 4.1.0.3 | 8.0 | 8.4 | 3.18 | `.` (aceita `\|`) | `name` |
| 4.1.0.4 | 8.1 | 8.5 | 3.24 | `.` (aceita `\|`) | `name` |

Em todas as versões o Twig roda com `autoescape` desligado.

O PHP máximo de cada faixa é o maior em que o próprio OpenCart roda, conferido pelo E2E. Acima dele, o core imprime avisos de obsoleto na página, os headers já foram enviados e o cookie de sessão do admin não é gravado:

- 4.0.0.0 a 4.0.1.1 no PHP 8.2: propriedades dinâmicas do core;
- 4.0.2.0 a 4.0.2.3 no PHP 8.4: parâmetro anulável implícito no Guzzle que vem com o OpenCart;
- 4.1.0.0 a 4.1.0.3 no PHP 8.5: `curl_close()` na moeda ECB do core, que o evento de moeda chama a cada `editSetting`. O aviso sai antes do JSON e quebra o salvar de qualquer configuração do admin, inclusive as do core.

### O que muda entre as versões

Toda diferença entre versões passa pela classe `Frenet\Platform`, criada com a constante `VERSION` da loja. O resto do código nunca compara versões.

| Ponto | Diferença | `Frenet\Platform` |
| --- | --- | --- |
| Rotas de links e AJAX | Até a 4.0.1.1 o roteador só aceita `\|` e remove o `.`; a partir da 4.0.2.0 converte `\|` em `.` | `getRoute()` usa `\|`, que funciona em todas |
| Ação de eventos | A ação gravada no banco não passa pela conversão: `\|` até a 4.0.1.1, `.` depois | `getEventAction()` |
| Registro de eventos | `addEvent()` recebe valores separados na 4.0.0.0 e um array a partir da 4.0.1.0 | `getEventArguments()` |
| Promoções | `product_special` até a 4.0.2.3; `product_discount` com `special` a partir da 4.1.0.0 | `hasProductSpecialTable()` |
| Variantes no botão do carrinho | O botão junta às opções todos os valores da variante na 4.0.0.0; da 4.0.1.0 à 4.0.2.1, só os listados no `override`; a partir da 4.0.2.2, só os que são chave do `override`. Até a 4.1.0.3 o carrinho recebe o produto mestre; na 4.1.0.4, a própria variante | `getVariantOptions()`, `addsVariantToCart()` |
| SKU | Coluna `sku` de `product` até a 4.1.0.0; a partir da 4.1.0.3, o admin grava em `product_code` (`code` `SKU`) e a atualização move a coluna para lá com o código `sku` e a apaga | `hasSkuInProductCode()` |
| Gatilho de eventos de controller | O gatilho usa a rota com o mesmo separador da ação: `admin/controller/sale/order\|history/after` até a 4.0.1.1, `.history` depois | `getControllerTrigger()` |
| Gatilho de eventos de model | O `Loader` dispara `model/<rota>/<método>` até a 4.0.2.3 e `model/<rota>.<método>` a partir da 4.1.0.0 | `getModelTrigger()` |
| Histórico do pedido pelo admin | O botão **History** chama `sale/order\|call&action=sale/order\|addHistory` até a 4.0.1.1, `sale/order.call&action=sale/order.addHistory` com `store_id` e `language` na 4.0.2, e `sale/order.call&call=history_add` com `store_id`, `language` e `currency` na 4.1 | `getHistoryCall()` |

Outras diferenças que o código precisa respeitar:

- **Nome do frete:** o checkout lê `title` até a 4.0.1.1 e `name` depois. O método de frete devolve as duas chaves, no método e em cada serviço.
- **Salvar no admin:** igual em todas as versões. O formulário envia por AJAX para um método `save()` separado, que responde JSON (`success` ou `error`). Um controller que redireciona deixa o lojista sem nenhuma mensagem.
- **Instalador:** a pasta da extensão é o nome do zip, por isso o pacote se chama sempre `opencartfrenetv4.ocmod.zip`. O `install.json` precisa de `name`, `version`, `author` e `link` (obrigatórios da 4.0.1.0 à 4.0.2.3).
- **Conversão de unidades:** `weight->convert()` e `length->convert()` recebem a unidade como texto na 4.0 e como número na 4.1.
- **Região geográfica:** `getGeoZone()` do core só existe a partir da 4.1; use SQL próprio.
- **Links no template:** `url->link()` já devolve o link com `&amp;`. Não use `|escape` nele: escapado de novo, o `user_token` some da URL e o `save()` da 4.0.0.0 responde a página de login, porque o `common.js` dessa versão não troca `&amp;` por `&` (a partir da 4.0.2.0 troca). Os outros valores do template são escapados.
- **Valores que vieram do formulário:** o `Request` do OpenCart passa todo o `$_POST` por `htmlspecialchars` antes do controller, e o valor é gravado já escapado. Para mostrar de novo num campo, decodifique com `html_entity_decode` antes do `|escape`: escapado duas vezes, o campo mostra `&amp;` e cada salvar escapa mais uma vez. A loja imprime o valor gravado como está.
- **Avisos que dependem do que foi salvo:** ficam num template à parte (`frenet_alert`), que o `index()` inclui e o formulário recarrega depois de cada salvar com `data-oc-load` e `data-oc-target`, do próprio `common.js`. Sem isso, o aviso de token ausente continua na tela depois de o lojista salvar o token.
- **Biblioteca nos controllers e models:** o OpenCart não conhece o namespace `Frenet` até o `autoloader->register()` do próprio método. Uma constante de classe que usa a biblioteca quebra a instalação do frete, porque o PHP resolve as constantes ao criar o objeto, antes de qualquer método: use a biblioteca só dentro dos métodos.
- **Endereço do cliente:** `getAddress()` do model `account/address` recebe só o `address_id` até a 4.0.1.1 e o `customer_id` e o `address_id` depois; o simulador lê o CEP do endereço padrão com SQL próprio.
- **Preço no carrinho:** o `Cart::getProducts()` do core muda a conta do preço entre as versões (desconto por quantidade, promoção, assinatura e variantes). O simulador não copia essa conta: usa o próprio `Cart` do core (veja `Frenet\Simulator\Cart`).
- **Página do produto:** o formulário `#form-product`, o `#input-quantity`, os erros `#error-option-<id>`, `#error-subscription` e o JS do botão do carrinho são os mesmos da 4.0.0.0 à 4.1.0.4. O evento `view/product/product/after` recebe o HTML por referência em todas.
- **Totais do pedido:** o `getTotals()` do model `checkout/cart` chama o `getTotal(array &$totals, array &$taxes, float &$total)` de cada total com `total_<código>_status` ligado, igual em todas as versões (na 4.0.0.0 o `$total` chega como inteiro e o PHP o converte). O admin instala um total pela rota `extension/<extensão>/total/<código>|install` até a 4.0.1.1 e `.install` depois (`Platform::getRoute()`).
- **Permissões:** o `removePermission()` do model `user/user_group` dá erro (`array_diff` sobre `null`) num grupo sem a lista `access` ou `modify` até a 4.0.2.2; a Frenet remove as permissões com SQL próprio (`Frenet\Permission`).
- **Funções de texto do core** (`oc_strlen`, `utf8_strlen`...) mudam de nome entre as versões; use as funções nativas `mb_*`.
- **Imposto do frete:** na 4.0.0.0 a 4.0.1.1 o próprio core não aplica imposto sobre nenhum frete.
- **Log do core:** na 4.0.0.0 o `Log` guarda as linhas e só grava o arquivo quando o objeto é destruído, no fim da requisição; nas outras versões grava na hora.
- **Checkout:** até a 4.0.1.1 frete e pagamento são escolhidos num `select`; a partir da 4.0.2.0, num modal aberto pelo botão "Choose".
- **Pedido sem frete:** na 4.0.2.2 e na 4.0.2.3, o e-mail do pedido (`catalog/controller/mail/order.php`) lê `shipping_method['name']` de um pedido sem frete; com a exibição de erros ligada, o aviso do PHP sai antes do JSON da confirmação e o checkout não vai para a página de sucesso, embora o pedido seja gravado. É do core, com ou sem a Frenet, e a 4.1.0.0 corrigiu. O E2E abre a página de sucesso quando a confirmação traz esse aviso.
- **Tela do pedido no admin:** `sale/order.info` é também o editor de pedido novo, sem `order_id`. O `getOrder()` traz `shipping_method` como texto e `shipping_code` até a 4.0.1.1 e como array (`name`, `code`) a partir da 4.0.2.0, e os dados da view mudam de nome entre as versões (`shipping_method` e `shipping_code`, depois `shipping_method_name` e `shipping_method_code`); por isso o rastreio decide pelo `getOrder()` (`Tracking::hasShipping()`). O cartão do histórico (`<div class="card mb-3">` antes do único `fa-comment"></i>`) e a tabela de produtos de **Minha conta** (o primeiro `<div class="table-responsive">` depois de `id="content"`) são os mesmos nas 7 versões.
- **Eventos de controller:** o retorno de um evento *before* da rota principal é ignorado na 4.0.0.0 e na 4.1; o evento *after* roda em todas, com os argumentos sempre num array. O `startup/permission` do admin confere a permissão de **acesso** da rota sem o método (`sale/order.history` confere `sale/order`).
- **Histórico do pedido:** o `sale/order.call` do admin cria uma instância da loja no próprio processo, sem HTTP e sem a liberação de IP da API (o `startup/api` não está nos *pre actions* dela); o `addHistory` da loja lê `order_id`, `order_status_id`, `comment`, `notify` e `override` do POST e devolve o erro como texto. Na 4.1, o próprio `call()` confere a permissão de modificar `sale/order` e exige o usuário da API da loja (`config_api_id`).
- **Exclusão de pedido:** até a 4.0.2.3, o botão **Delete** do admin passa pelo `sale/order.call` e o `deleteOrder()` roda no model `checkout/order` da loja; na 4.1, no model `sale/order` do admin. O `editOrder()` nunca chama o `deleteOrder()`.
- **Atualização do módulo:** a partir da 4.0.1.0, o Instalador só remove um pacote depois que as extensões dele são desinstaladas, e desinstalar o frete apaga as configurações `shipping_frenet_*`. Desinstalar o frete Frenet desinstala também o total Frenet. Pelo Instalador, a atualização perde o token; copiando os arquivos novos sobre `extension/opencartfrenetv4/` (FTP ou gerenciador de arquivos), as configurações continuam.

### Regras de PHP

O código precisa rodar no PHP 8.0 e não pode gerar aviso no PHP 8.5.

- Liberado no PHP 8.0: tipos de união, `mixed`, `match`, nullsafe (`?->`), argumentos nomeados, promoção de propriedades no construtor, `str_contains` e afins.
- Proibido, porque só existe a partir do PHP 8.1: `readonly`, `enum`, `never`, `new` em valor padrão de parâmetro e a sintaxe `strlen(...)` de callable.
- Sem `declare(strict_types=1)` no módulo: as APIs do core mudam de tipo entre as versões (como `convert()` acima) e o OpenCart 4 não usa `strict_types`. Os testes podem usar.
- Sem `curl_close()`, obsoleta no PHP 8.5.
- Declare toda propriedade das classes que estendem `Controller` e `Model` do core: o `__set` do core só aceita objetos.

O `composer compat` (PHPCompatibility com `testVersion 8.0-`) e o `php -l` do CI, do PHP 8.0 ao 8.5, barram a maior parte disso. Os testes unitários rodam do PHP 8.2 ao 8.5 e falham com qualquer aviso de obsoleto, notice ou saída na tela.

### Regras de Twig

Os templates precisam funcionar do Twig 3.3 ao 3.24. Como não há `autoescape`, todo valor impresso passa por `|escape` (ou `|escape('js')` dentro de JavaScript).

## Estrutura

O repositório é a própria extensão: o zip leva `install.json`, `admin/`, `catalog/` e `system/` da raiz. O resto (testes, ferramentas e documentação) fica fora do pacote.

```
install.json                 metadados do pacote
admin/                       controller, idiomas e templates da configuração e do painel de rastreio
catalog/                     model de frete, controller e templates do simulador e do rastreio em Minha conta, idiomas da loja
system/library/frenet/       biblioteca do módulo (namespace Frenet)
tests/unit/                  PHPUnit
tests/mock/                  mock da API REST da Frenet
tests/e2e/                   instalação numa loja OpenCart 4 limpa, com o Playwright
```

### Biblioteca

As classes de `system/library/frenet/` ficam no namespace `Frenet`, com os mesmos nomes do módulo do OpenCart 3, para uma correção de regra de negócio entrar nos dois módulos do mesmo jeito. Os arquivos seguem o padrão do autoloader do OpenCart 4: o nome da classe em snake_case (`Frenet\Http\Client` em `http/client.php`, `Frenet\Quote\UnavailableException` em `quote/unavailable_exception.php`).

O namespace que o OpenCart 4 dá às bibliotecas de extensão muda entre as versões (`Opencart\System\Extension\…` na 4.0.0.0, `Opencart\System\Library\Extension\…` depois). Por isso o módulo registra o próprio prefixo no autoloader do core, igual em todas, antes de usar qualquer classe:

```php
$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');
```

| Classe | Função |
| --- | --- |
| `Frenet\Config` | Leitura tipada das configurações `shipping_frenet_*`, com as classes de kg e cm, as classes padrão da loja (`config_weight_class_id` e `config_length_class_id`), as medidas mínimas (padrão 2 × 11 × 16 cm) e o peso padrão (1 kg); um valor vazio, zero ou que não é número volta ao padrão. O simulador fica ligado e com 60 cotações por IP e minuto até o lojista mudar. A taxa de produtos virtuais vale 0 desligada ou com valor que não é maior que zero (aceita vírgula). A divisão em pacotes vem desligada, com peso máximo de 30 kg (`CORREIOS_MAX_WEIGHT`), e a quantidade máxima por linha é 5000 quando está vazia ou não é um inteiro maior que zero |
| `Frenet\VirtualFee` | Taxa de um carrinho: o valor da configuração quando algum produto com quantidade tem `shipping = 0` e, se o carrinho também tem produto com envio, o frete da sessão é Frenet (array com `code` `frenet.*` desde a 4.0.2.0, a própria string `frenet.*` antes), senão 0; e o nome da taxa, ou o padrão do idioma da loja com o nome em branco |
| `Frenet\Permission` | Tira uma rota das permissões `access` e `modify` de todos os grupos de usuários, sem mexer nos grupos sem a rota ou sem as listas |
| `Frenet\Postcode` | Diz se o endereço pode ser cotado (CEP com 8 dígitos no Brasil, pontos, hífen e espaços aceitos, e qualquer CEP nos outros países), formata o CEP como `00000-000` e acha o estado pelas faixas dos Correios (Rondônia de 76800 a 76999, Mato Grosso até 78999) |
| `Frenet\GeoZone` | Diz se o país e a zona do endereço estão na região geográfica escolhida, o país inteiro incluído, e se a região ainda existe |
| `Frenet\UnitClass` | Acha as classes de peso e medida da loja cuja unidade é `kg` e `cm`, usadas enquanto a configuração não escolhe outras |
| `Frenet\Log` | Grava em `frenet.log`. Erros sempre; detalhes só com debug ligado. Mascara o `token` em qualquer nível do contexto |
| `Frenet\Platform` | O que muda entre as versões do OpenCart 4 (tabela acima) |
| `Frenet\Http\Client` | POST via cURL com tempo limite, só HTTP/HTTPS, sem seguir redirecionamento, TLS verificado; `postAll()` envia várias requisições ao mesmo tempo com `curl_multi`, numa conexão HTTP/2 só quando a libcurl permite (`CURLOPT_PIPEWAIT`), e devolve a resposta ou a falha de cada uma na chave dela |
| `Frenet\Http\Response` | Status e corpo da resposta, com `isSuccessful()` (2xx) e `isRefused()` (4xx que não vale repetir) |
| `Frenet\Http\Exception` | Falha de transporte (DNS, conexão, TLS ou tempo limite) |
| `Frenet\Module` | Versão do módulo, exibida no admin e enviada no `User-Agent` |
| `Frenet\Api` | Cotação pela cache (`Frenet\Quote\Cache`) ou pela API REST da Frenet por HTTPS, com o token e o `User-Agent` `Frenet-OpenCart4/<versão> (OpenCart <versão>)`. Repete tempo esgotado, falha de conexão, 5xx, 408, 429 e resposta ilegível até o número de tentativas, com 0,3 s entre elas; os outros 4xx nunca são repetidos. `quoteAll()` cota várias requisições ao mesmo tempo, com uma rodada em paralelo por tentativa que reenvia só as que falharam; requisições iguais (mesma chave de cache) saem uma vez só e dividem a resposta, e `getSentCount()` conta as enviadas à Frenet, sem as da cache. O `quote()` é o `quoteAll()` de uma requisição. Cada falha vai para o `frenet.log`; com debug, também a requisição e a resposta, sem o token, e a cotação servida pela cache. Se a cache não puder ser lida ou gravada, o erro vai para o log e a cotação segue pela API |
| `Frenet\Quote\Cache` | Guarda no `$this->cache` do OpenCart, por 10 minutos (`Cache::TTL`), a resposta com pelo menos um serviço, mesmo que outros tenham vindo com `Error`. A chave é o hash do token e do corpo da requisição: outra conta, outro CEP ou qualquer mudança no carrinho, no cupom ou nas configurações enviadas consulta a Frenet de novo. Falha, 4xx, JSON inválido e resposta sem serviço nunca entram na cache. A validade vai no `set()` do core, que no OpenCart 4 aceita uma por entrada (o cache em arquivo apaga o arquivo depois de 10 minutos, e não do `cache_expire` da loja), e também dentro da entrada, porque o `get()` do cache em arquivo até a 4.0.2.3 não confere a validade: na 4.0.0.0 e na 4.0.1.1, o arquivo vencido só é apagado no começo da requisição seguinte, e da 4.0.2.0 à 4.0.2.3, só em 1 de cada 100 requisições, então ele continua saindo da cache. Os avisos de PHP do adaptador de arquivos (duas cotações iguais ao mesmo tempo disputando o mesmo arquivo) não chegam à página, onde sairiam antes do JSON do checkout. Só leitura no simulador quando o cache da loja é em arquivo (`cache_engine` `file`, o padrão), para uma rota pública não encher o disco com um arquivo por CEP |
| `Frenet\Quote\Request` / `Frenet\Quote\Item` | Corpo da cotação (`PlatformName` `OpenCart4`) e cada item do carrinho, com o SKU, as categorias e o preço de venda de uma unidade. `Request::withItems()` monta a cotação de um pacote: os mesmos CEPs e cupom, só os itens dele e o valor declarado desses itens |
| `Frenet\Quote\Builder` | Monta a cotação só com os itens que exigem envio (`shipping = 1`). Converte o peso para kg e as medidas para cm pelo `Weight` e `Length` do core, sobe as medidas abaixo do mínimo ao mínimo e usa o peso padrão para o produto sem peso. O core converte uma classe que não conhece com o fator 1, sem avisar; por isso, o produto com uma classe que a loja não tem (classe 0 de uma importação, classe apagada ou sem nome no idioma da loja) é convertido a partir da classe padrão da loja, ou tomado como kg e cm quando a loja não tem padrão, e fica em `getUnknownUnits()`. O valor declarado é o preço de venda (com a promoção) × a quantidade dos itens enviados, sem o cupom, que vai no `Coupom`. Cada linha vai com no máximo a quantidade máxima por linha (`Config::getMaxUnitQuantity()`), e o valor declarado acompanha a quantidade cotada |
| `Frenet\Quote\Catalog` | SKU e categorias de cada produto. Pelo `Platform`, o SKU sai da coluna `oc_product.sku` até a 4.1.0.0 e de `oc_product_code` a partir da 4.1.0.3, com o código `SKU` do admin ou `sku` da atualização; sem SKU, vai o modelo. As categorias são as ativas da loja, no idioma da loja, separadas por `|` |
| `Frenet\Quote\Parser` | Lê a resposta, com a lista de vários serviços, de um só serviço ou o serviço fora da lista. Separa os serviços com `Error` (com o `Msg` e a transportadora) e guarda o `Message` geral; deixa de fora os que não têm código ou preço. Cada serviço tem o próprio prazo, sem herdar o do anterior, e guarda a transportadora (`Carrier`), que reconhece os Correios na divisão em pacotes, e o `Msg` |
| `Frenet\Quote\Result` | Serviços oferecidos, serviços com erro e `Message` da resposta |
| `Frenet\Quote\Service` | Serviço oferecido, com o nome do checkout pela mensagem de prazo (`%s` serviço, `%d` dias) e, quando a Frenet manda, o `Msg` entre parênteses, como o `appendInformation()` do Magento 2. O nome e o `Msg` saem escapados, porque os templates do core imprimem o nome do frete como HTML |
| `Frenet\Quote\Exception` | Resposta da API que não serve como cotação (erro HTTP ou JSON inválido) |
| `Frenet\Quote\UnavailableException` | Cotação que não veio depois de todas as tentativas ou que a API recusou (4xx) |
| `Frenet\Simulator\Cart` | Produto da página como o `Cart` do core o teria sozinho no carrinho de um visitante: o próprio `Cart::getProducts()` da loja calcula preço (desconto, promoção, assinatura), opções, variante e peso, com o registro da loja, um cliente visitante e a `CartTable` no lugar do banco |
| `Frenet\Simulator\CartTable` | Banco da loja com a tabela `cart` trocada: o `SELECT * FROM cart` devolve só o produto da página, com a quantidade, as opções e a assinatura escolhidas; qualquer outra leitura da tabela volta vazia e qualquer gravação (`DELETE`, `UPDATE`, `INSERT`) é ignorada. As outras consultas vão ao banco da loja. O carrinho real do cliente nunca é lido nem alterado |
| `Frenet\Simulator\Origin` | Recusa a cotação que o navegador diz vir de outro site, pelo `Origin` (comparado com o host da requisição e da loja) ou, sem ele, pelo `Sec-Fetch-Site: cross-site` |
| `Frenet\Simulator\ClientIp` | IP do visitante: atrás de um proxy da rede da loja (balanceador), o último endereço público do `X-Forwarded-For`; vindo de um endereço da Cloudflare, o `CF-Connecting-IP`; senão, o `REMOTE_ADDR` |
| `Frenet\Tracking` | Regras do rastreio: `fromPost()` desfaz o `htmlspecialchars` que o `Request` do core aplica no POST, para o link com `&` ser gravado como foi digitado; código só com letras e números até 50 caracteres, link opcional com `https://` até 255 caracteres e sem espaço, aspas ou `<>`, e só com código; `hasShipping()` diz se o pedido do `getOrder()` tem forma de entrega, nas duas formas do `shipping_method`; `restoreUrl()` desfaz esse escape só no link salvo dentro do comentário do histórico; `addTo()` junta `frenet_tracking_code` e `frenet_tracking_url` ao pedido que tem código, sem mexer na coluna `tracking` do afiliado |
| `Frenet\Tracking\Store` | Tabela `frenet_order` (`order_id`, código, link e data), com `find()` e `save()`; salvar sem código apaga a linha. Se a tabela não existir (atualização por FTP antes de abrir a configuração), cria e repete; se nem isso der, lança o erro da consulta |
| `Frenet\Simulator\RateLimit` | Conta as cotações de cada IP por minuto na tabela `frenet_simulator_limit` (hash SHA-256 do IP, contagem e fim do minuto), com um `INSERT … ON DUPLICATE KEY UPDATE` por cotação. Acima do limite, devolve os segundos até o minuto acabar e grava o bloqueio uma vez por minuto no `frenet.log`. IPv6 conta pela rede /64 e IPv4 mapeado em IPv6 como IPv4. De vez em quando, apaga até 100 IPs de minutos passados a partir de um ponto aleatório da chave. Se a tabela não existir (atualização por FTP antes de abrir a configuração), cria e conta; se nem isso der, cota assim mesmo e grava o erro. `hit()` recebe quantas cotações contar, para a simulação dividida em pacotes contar cada cotação enviada à Frenet |

### Configurações da versão 1.0.0

A versão 1.0.0 guardava o token em `shipping_frenet_contrato_token`. Até a configuração ser aberta, `Frenet\Config::getToken()` usa essa chave quando `shipping_frenet_token` está vazia, e a cotação continua funcionando. Ao abrir a configuração, o admin move o token para `shipping_frenet_token` e apaga `shipping_frenet_contrato_token`, `shipping_frenet_contrato_codigo` e `shipping_frenet_contrato_senha`.

### Admin e loja

O model de frete (`catalog/model/shipping/frenet.php`) usa a biblioteca e devolve `title` e `name` no método e em cada serviço. Quando a cotação falha, por qualquer motivo, inclusive um erro inesperado, o bloco Frenet do checkout mostra só "O frete Frenet está indisponível no momento…" (`error_unavailable`), os outros fretes continuam, e o motivo vai para o `frenet.log`; num erro inesperado, o log guarda também a classe e o arquivo e a linha onde ele aconteceu. Quando a Frenet não devolve nenhum serviço, o bloco mostra `error_no_services` e o log guarda o `Message`. A configuração tem tempo limite (2 a 10 s, padrão 5), tentativas (1 a 3, padrão 3) e debug. Com 0,3 s entre as tentativas, a cotação que falha leva no máximo tempo limite × tentativas + 0,3 s × (tentativas − 1), ou seja, 15,6 s no padrão e 30,6 s no máximo. O endereço do Brasil sem CEP de 8 dígitos não vai para a Frenet: o bloco pede um CEP válido (`error_postcode`). A cotação leva só os itens com envio, em kg e cm, com o SKU, as categorias e o valor declarado da `Frenet\Quote\Builder`; a configuração escolhe as classes de kg e cm (até ser salva, valem as classes da loja com essas unidades; sem nenhuma, a configuração fica em branco e o log pede para escolher a classe), as medidas mínimas e o peso padrão; um mínimo ou peso padrão vazio, zero ou negativo é salvo com o padrão. Se o SKU e as categorias não puderem ser lidos, a cotação vai com o modelo como SKU e o motivo fica no log. O peso e as medidas chegam à Frenet sempre em kg e cm, no checkout e no simulador; um produto com uma classe de peso ou medida que a loja não tem vai convertido a partir da classe padrão da loja e é registrado no log (como erro no checkout e só com debug no simulador), para o lojista corrigir o cadastro. A mesma cotação feita nos últimos 10 minutos sai da cache, sem chamar a Frenet: no checkout até a 4.0.1.1, que cota ao abrir a página e de novo ao escolher o endereço, a segunda já sai da cache. Com uma região geográfica escolhida, o frete Frenet só aparece para endereços dentro dela; se a região foi excluída, ele não aparece e o log pede outra. Cada serviço leva a classe de imposto da configuração, e o nome mostra o prazo da Frenet mais os dias adicionais, com a mensagem do lojista ou a do idioma (`text_delivery_time`), a menos que o prazo esteja desligado.

O admin segue o padrão do OpenCart 4: `index()` monta o formulário e `save()` responde JSON. Com o CEP de origem sem 8 dígitos, o frete habilitado sem token ou o limite do simulador com algo além de dígitos, nada é gravado e cada erro aparece no campo (`error.postcode`, `error.token`, `error.simulator_limit`), com o aviso no topo (`error.warning`). Ao salvar, o CEP vai como `00000-000`, os números saem da faixa aceita ou voltam ao padrão com um aviso na mensagem de sucesso, e a resposta devolve os valores salvos para o formulário. O token fica num campo de senha e nunca volta para a tela; em branco, o token salvo continua. Todo valor do template é escapado, porque o Twig do OpenCart 4 roda sem `autoescape`. Ao abrir a configuração, o admin move o token da 1.0.0 e avisa que a Chave e a Senha foram removidas; sem token, avisa que a Frenet não cota; com a região excluída, avisa para escolher outra. O limite do simulador em branco é salvo como 60. Os controllers e o model entram no fixer e no PHPCompatibility; o PHPStan continua só na biblioteca, porque o model e o controller leem o registro do core, sem tipos, e a regra de negócio fica na biblioteca.

### Simulador na página do produto

O evento `catalog/view/product/product/after` (código `frenet_simulator`) chama `addSimulator()` do controller `catalog/controller/shipping/frenet.php`, que coloca o bloco `frenet_simulator` logo depois do `</form>` do `#form-product`. O bloco só aparece com o frete Frenet habilitado, o simulador ligado, o token salvo e um produto com envio. O admin registra o evento e cria a tabela do limite ao instalar a Frenet e toda vez que a configuração é aberta por quem pode modificá-la, porque uma atualização por FTP não roda o `install()`; o evento é gravado de novo se a ação ou o gatilho estiverem diferentes, e o status que o lojista escolheu em **Extensions → Events** é mantido. Desinstalar apaga o evento e a tabela. Se a tabela não puder ser criada ou apagada (usuário do banco sem `CREATE` ou `DROP`), o erro vai para o `frenet.log` e a configuração e a desinstalação continuam; sem a tabela, o simulador cota sem o limite e grava o erro.

A rota `quote` recebe o `#form-product` serializado (produto, quantidade, opções e assinatura) e o CEP, e responde JSON. Na ordem:

1. Simulador desligado: só `disabled`, sem mensagem. A página que já estava aberta tira o bloco do simulador, e o aviso fica na configuração, quando o campo está em **Disabled**.
2. `Origin` de outro site: 403.
3. IP acima do limite: 429 com `Retry-After` e `error.warning`.
4. CEP sem 8 dígitos ou fora das faixas dos Correios: `error.frenet_postcode`.
5. Quantidade menor que 1 ou maior que a quantidade máxima por linha: `error.quantity`.
6. Produto que a loja não vende ou sem envio: `error.warning`.
7. Opção obrigatória vazia e assinatura não escolhida, como o botão do carrinho do core confere: `error.option_<id>` e `error.subscription`. Antes, as opções recebem os valores da variante e o produto vira o mestre como o botão do carrinho da versão faz (`Frenet\Platform`), para a simulação de uma variante cotar o mesmo produto que o carrinho.
8. Quantidade abaixo do mínimo do produto: `error.quantity`.
9. Se o `Cart` do core não devolve o produto que a loja vende (por exemplo, uma extensão mudou a consulta da tabela `cart`), `error.warning` e uma linha de erro no `frenet.log`.
10. Cotação com o produto do `Frenet\Simulator\Cart`, o endereço montado do CEP (país Brasil e estado das faixas dos Correios, para a região geográfica e o imposto valerem como no checkout) e os endereços de imposto como o `startup/tax` do core, com o CEP no lugar do endereço de entrega: `quote` com o nome e o preço de cada serviço, ou `error.warning` com a mensagem do bloco Frenet do checkout.

As chaves de erro são as do botão do carrinho, e o JS do bloco marca os campos do mesmo jeito (`is-invalid` e `#error-<chave>` com `d-block`); a quantidade e os avisos aparecem no próprio bloco. A cotação é a do checkout, com duas diferenças: uma tentativa só, e problemas da resposta da Frenet (serviços com erro, resposta sem serviço) gravados no log só com debug, porque compradores simulam muito mais do que fecham pedidos. Cada simulação conta uma vez no limite antes da cotação, mesmo quando sai da cache; depois dela, o controller soma as cotações que a divisão em pacotes enviou a mais (`getSentQuotes()` do model, contado pela `Api` sem as respostas da cache), então uma simulação de 2 pacotes conta 3 e o limite segura as chamadas à Frenet, não só os cliques. Erro inesperado na rota vira `error_unavailable`, com a classe e o local no log.

A rota `postcode` devolve o CEP do endereço de entrega da sessão ou, para o cliente logado, do endereço padrão, com `Cache-Control: no-store, private`. O JS chama a rota na primeira vez que o visitante foca o campo e, para o cliente logado, ao abrir a página. Enquanto uma simulação está em andamento, outro Enter ou clique fica guardado e só é enviado se o CEP ou o formulário mudaram.

### Rastreio do pedido

O lojista informa à mão o código e o link de rastreio de cada pedido, no admin. O módulo guarda os dois numa tabela própria, `frenet_order`, e não na coluna `tracking` de `order`, que é o código de afiliado do OpenCart. Os nomes `frenet_tracking_code` e `frenet_tracking_url` são os dos módulos da Frenet para WooCommerce e Magento 2.

| Evento | Gatilho | Ação |
| --- | --- | --- |
| `frenet_tracking_admin_panel` | `admin/view/sale/order_info/after` | `addTrackingPanel()`: painel `frenet_tracking` antes do cartão do histórico, só num pedido salvo com forma de entrega ou com código salvo |
| `frenet_tracking_admin_save` | `admin/controller/sale/order.history/after` | `saveTracking()`: só age no POST com `frenet_tracking`; confere a permissão de **modificar** `sale/order`, valida, grava e troca a saída pelo JSON |
| `frenet_tracking_admin_history` | `admin/controller/sale/order.call/before` | `restoreTrackingLink()`: só age no POST com `frenet_tracking`; troca, no comentário, o link salvo do pedido escapado pelo `Request` do core pelo link como foi digitado |
| `frenet_tracking_admin_order` | `admin/model/sale/order.getOrder/after` | `addTrackingToOrder()` |
| `frenet_tracking_order` | `catalog/model/checkout/order.getOrder/after` | `addTrackingToOrder()` |
| `frenet_tracking_account` | `catalog/view/account/order_info/after` | `addTrackingInfo()`: código e link antes dos produtos, em **Minha conta** |
| `frenet_tracking_admin_delete` | `admin/model/sale/order.deleteOrder/after` | `deleteTracking()` (4.1) |
| `frenet_tracking_delete` | `catalog/model/checkout/order.deleteOrder/after` | `deleteTracking()` (até a 4.0.2.3) |

Os gatilhos e as ações seguem o separador da versão (`Frenet\Platform`). O painel salva pela rota `sale/order.history` do core, e não por uma rota da Frenet, para que quem pode modificar pedidos salve o rastreio sem ter acesso à extensão, como no OpenCart 3. O JSON traz `success`, o comentário no idioma do pedido (o `Language` do OpenCart 4 não cai no en-gb, então a Frenet carrega o idioma do pedido e, sem ele, o en-gb) e o `order_status_id` atual; o JS então chama o `sale/order.call` da versão (`Platform::getHistoryCall()`) com esse status, `notify` do **Notificar cliente** e `override=1`, para uma extensão antifraude não mudar a situação. O `Request` do core escapa o comentário (`&` vira `&amp;`), e o e-mail de atualização do pedido, que é só texto, mostraria o link quebrado; por isso o JS manda `frenet_tracking` também nessa chamada, e `restoreTrackingLink()` devolve só o link salvo do pedido ao que foi digitado, antes de o core copiar o POST para a loja. O resto do comentário segue escapado, e o link salvo já foi validado sem aspas nem `<>`. Se o histórico falhar, o rastreio continua salvo e o painel avisa com o motivo. Quem só tem acesso a `sale/order` vê os campos sem poder editar, e o POST responde `error.warning`.

O admin registra os eventos e cria a tabela ao instalar e toda vez que a configuração é aberta, como o simulador; desinstalar apaga os eventos e a tabela. Ler o rastreio nunca derruba a tela do pedido: o erro vai para o `frenet.log` e o pedido segue sem as chaves.

### Taxa de produtos virtuais

O lojista que vende produtos sem envio (e-book, serviço, download), com **Requires Shipping** em **No** no cadastro, cobra uma taxa fixa por pedido com esses produtos, como no OpenCart 3 e no WooCommerce. A configuração da Frenet tem **Taxa de produtos virtuais** (vem desligada), **Valor da taxa** e **Nome da taxa** (em branco usa "Taxa de processamento do pedido", `text_frenet_virtual_fee`). Ligar sem valor maior que zero, ou digitar um valor inválido com a taxa desligada, não salva e mostra `error.virtual_fee_amount` no campo; o valor volta ao formulário com duas casas e o separador decimal do idioma do admin.

A taxa sempre vai pelo total do pedido `extension/opencartfrenetv4/total/frenet` (código `frenet`), que soma uma linha e o imposto da taxa, só com a Frenet habilitada. Ela fica fora do `cost` dos serviços Frenet porque o total de cupom do core desconta o `cost` inteiro do frete da sessão quando o cupom dá frete grátis: com a taxa dentro do frete, o cupom levava a taxa junto.

- **Carrinho com produtos com e sem envio:** a linha só aparece com um frete Frenet na sessão. Com outro frete, ou antes de o comprador escolher o frete, nenhuma taxa. A região geográfica não é conferida de novo: o frete Frenet só aparece para endereços de entrega dentro dela.
- **Carrinho só com produtos sem envio:** o OpenCart pula a etapa de frete, e a linha aparece sempre. O total confere a região geográfica pelo endereço de pagamento da sessão ou, antes de o comprador informá-lo, pelo endereço da loja.
- Um cupom com frete grátis não tira a taxa: ele desconta só o frete. O desconto em produtos do cupom segue o core.
- **Carrinho só com produtos com envio:** nada muda. O simulador da página do produto cota um produto com envio, então nunca soma a taxa.

A taxa usa o **Grupo de impostos** e a **Região geográfica** da Frenet. Salvar a configuração com a taxa ligada instala o total, se ainda não estiver instalado, como o core instala um total (extensão, permissões de acesso e modificação para o grupo do usuário e `install()` do total, que liga o total na posição do total de frete); a mensagem de sucesso avisa. A tela do total em **Extensions → Extensions → Order Totals** tem só a posição e um link para a configuração da Frenet; sem o controller, a lista de totais do core não mostraria o total. Desinstalar a Frenet desinstala o total, apaga as configurações `total_frenet_*` e tira as permissões do total de todos os grupos.

### Divisão em pacotes

Os Correios não cotam um pacote acima de 30 kg, então um carrinho mais pesado ficava sem PAC e SEDEX. Com a **Divisão em pacotes** ligada (vem desligada), o carrinho mais pesado que o **Peso máximo por pacote** (padrão 30 kg) é cotado em pacotes, com a regra do OpenCart 3 3.0.0 e da Multi-cotação do Magento 2 2.4.9.3 (`PackagesCalculator`, `Package::planQuantitiesFor`, `PackageMatching`):

| Classe | Papel |
| --- | --- |
| `Frenet\Quote\Splitter` | Com o carrinho dentro do limite, cota uma vez, como sem a divisão. Acima, monta os pacotes e cota o carrinho inteiro (`full`) e cada pacote de uma vez (`Api::quoteAll()`). Quando uma unidade pesa mais que o pacote, cota o carrinho inteiro e registra o motivo. Registra também cada parte que não pôde ser cotada e o que ela tirou do checkout (os Correios, num pacote; as demais transportadoras, no carrinho inteiro), inclusive a recusa 4xx, que a `Api` não registra por não repetir; pacotes iguais saem numa linha só ("Packages 1, 2 could not be quoted"). Esses registros são erro no checkout e só debug no simulador |
| `Frenet\Quote\Packer` | O `Package::planQuantitiesFor()` do Magento 2: enche os pacotes na ordem do carrinho, dividindo a quantidade de uma linha entre o espaço que sobra no pacote atual, pacotes cheios e um último com a sobra. Compara os pesos em quilos, em décimos de grama inteiros (a unidade arredonda para cima e a capacidade para baixo: 300 unidades de 0,1 kg cabem em 30 kg, e 200 de 0,333333 kg ficam 89/89/22). Não limita o número de pacotes, como o Magento 2; a proteção é a **Quantidade máxima por linha** (padrão 5000), que o `Builder` aplica a cada linha e o simulador confere |
| `Frenet\Quote\Matcher` | Soma cada serviço dos Correios (transportadora exatamente `Correios`) entre os pacotes, com o maior prazo, só quando todos os pacotes o cotaram; as demais transportadoras vêm da cotação do carrinho inteiro, e os Correios dela, acima do limite, são descartados com os erros deles. Dos pacotes, só os erros dos Correios seguem para o log, com "Package N:". O serviço juntado leva as mensagens (`Msg`) dos pacotes sem repetir, separadas por `; `. Saem os Correios juntados primeiro, na ordem em que os pacotes os trazem, e depois as demais transportadoras na ordem da API. Se o carrinho inteiro falhar, os Correios dos pacotes ainda aparecem; se nada puder ser oferecido e alguma cotação falhou, a falha segue como `UnavailableException` |

As cotações saem ao mesmo tempo (`curl_multi`), então a etapa de frete leva o tempo da cotação mais lenta, e não a soma. Pacotes iguais (por exemplo, os pacotes cheios de um mesmo produto) são cotados uma vez só, e a cache de cotações vale para cada pacote: o mesmo carrinho, de novo, não chama a Frenet. Cada pacote declara o valor dos próprios produtos e leva o cupom da sessão. O peso é sempre comparado em quilos, porque o `Builder` já converteu cada produto para a classe do quilo. O simulador divide como o checkout, com uma tentativa só, e cada cotação que ele envia à Frenet conta no limite por IP.

Com a divisão ligada, um peso máximo acima de 30 kg salva com o aviso de que os pacotes mais pesados ficam sem PAC e SEDEX (`text_package_over_correios`). Um peso que não é maior que zero volta a 30, e uma quantidade máxima vazia ou que não é um inteiro maior que zero volta a 5000, com o aviso na mensagem de sucesso.

O `Msg` que a Frenet manda num serviço válido (uma restrição de entrega, uma taxa aplicada) aparece entre parênteses no nome do frete, com ou sem a divisão, como no Magento 2.

## Padrão de código

O módulo segue o padrão de código do OpenCart 4: o `.php-cs-fixer.php` é o da versão 4.1.0.4 do OpenCart, sem mudanças nas regras. Tabs, variáveis e arquivos em snake_case, classes e métodos em camelCase.

- Classes de fora do arquivo entram por `use`, com alias quando o nome coincide (`use Opencart\System\Engine\Config as CoreConfig;`).
- Todo método tem um docblock com o resumo em uma linha e os tipos em `@param` e `@return`. O construtor só com propriedades promovidas não tem docblock.
- Sem comentários no meio do código.
- Linhas de até 120 colunas, com o tab contando 4. Chamada ou array que não cabe vai com um argumento ou item por linha; condição ou expressão longa ganha uma variável com nome que diga o que ela é; SQL e textos longos quebram com o `.` no começo da linha seguinte. O `composer compat` barra a linha longa (`Generic.Files.LineLength` no `phpcs.xml.dist`) nos mesmos arquivos do PHPCompatibility; os arquivos de idioma e os testes ficam de fora, porque cada texto de idioma é uma linha só.
- Os arquivos de `admin/` e `catalog/` entram no fixer e no PHPCompatibility à medida que forem reescritos (`.php-cs-fixer.php` e `phpcs.xml.dist`).

As classes de teste são `final`, e por isso o fixer exige `self::` nas asserções. Casos da mesma regra com entradas diferentes usam `#[TestWith]` ou `#[DataProvider]`.

Para o PHPStan e os testes, `tests/stubs/opencart.php` imita o `Config`, o `Registry`, o `Log`, o `Cache`, o `DB`, o `Weight` e o `Length` do core do OpenCart 4, e o `Cart` reduzido ao que o simulador usa: apaga carrinhos antigos, lê a tabela `cart` e o produto de cada linha.

O PHPStan roda no nível 10, o mais alto, com o `phpstan-strict-rules` e, nos testes, com o `phpstan-phpunit`. Valor `mixed` (como o que vem do `Config` do core) é conferido com `is_scalar()`, `is_numeric()` e afins antes de qualquer cast, e condições usam comparações explícitas (`!== []`, `> 0`) em vez de valores verdadeiros ou falsos.

## Comandos

As ferramentas rodam com o Composer (dependências só de desenvolvimento, fora do pacote). Sem PHP na máquina, use o Docker:

```bash
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD":/app -w /app composer:2 composer check
```

| Comando | O que faz |
| --- | --- |
| `composer check` | roda `cs`, `compat`, `phpstan` e `test`, como o CI |
| `composer cs` / `composer cs-fix` | confere / aplica o padrão de código |
| `composer compat` | PHPCompatibility do PHP 8.0 em diante e linhas de até 120 colunas em `system/library/frenet`, nos controllers e nos models |
| `composer phpstan` | PHPStan nível 10 com as regras estritas: a biblioteca analisada como PHP 8.0 (`phpstan.neon.dist`) e os testes como PHP 8.2, o mínimo do PHPUnit 11 (`phpstan.tests.neon.dist`) |
| `composer test` | PHPUnit; sobe o mock da Frenet sozinho na porta 8765 e falha com avisos de obsoleto, notices e saída na tela |
| `composer lint` | `php -l` em `admin/`, `catalog/` e `system/` com o PHP atual |

Para conferir a sintaxe numa versão específica do PHP:

```bash
docker run --rm -v "$PWD":/app -w /app php:8.0-cli sh -c 'find admin catalog system -name "*.php" -print0 | xargs -0 -n1 php -l'
```

## Mock da API da Frenet

`tests/mock/router.php` é o mesmo mock do módulo do OpenCart 3:

| Rota | Resposta |
| --- | --- |
| `POST /shipping/quote` sem header `token` | 401 |
| `POST /shipping/quote` com header `token` | 200 com PAC e SEDEX (`tests/mock/fixtures/quote.json`) |
| `POST /shipping/quote` com `token: single-service` | 200 só com SEDEX |
| `POST /shipping/quote` com `token: empty` | 200 sem serviços, com `Message` |
| `POST /shipping/quote` com `token: with-errors` | 200 com SEDEX, Jadlog sem `DeliveryTime` e Mini Envios com `Error` |
| `POST /shipping/quote` com `token: flaky` | alterna 503 e 200, começando pelo 503 |
| `POST /shipping/quote` com `token: packages` | 200 pelo peso enviado, com o limite dos Correios: PAC (R$ 10 + R$ 1/kg, de 5 a 30 kg, 7 dias), SEDEX (R$ 20 + R$ 2/kg, até 30 kg, 6 dias acima de 20 kg e 3 até 20 kg) e Jadlog (R$ 50 + R$ 1/kg, sem limite) |
| `POST /shipping/quote` com `token: packages-msg` | como `packages`, com um `Msg` em cada serviço que pode ser oferecido: PAC "Área de risco" a partir de 30 kg e "Entrega aos sábados" abaixo, SEDEX "Área de risco" e Jadlog "Coleta em 2 dias úteis" |
| `POST /shipping/quote` com `token: packages-busy` | como `packages`, mas 429 para a cotação de exatamente 15 kg, o segundo pacote de um carrinho de 45 kg |
| `POST /shipping/quote` com `token: status-503` (ou outro código) | responde com esse status HTTP |
| `/mock/status/{código}` | responde com esse status HTTP |
| `POST /shipping/quote` com `token: slow` | espera 5 s e responde PAC e SEDEX, para testar o tempo limite da cotação |
| `/mock/delay/{segundos}` | espera antes de responder, para testar tempo limite |
| `/mock/redirect` | 302 para `/mock/echo`, para conferir que o cliente não segue redirecionamento |
| `/mock/echo` | devolve método, headers e corpo recebidos |

Para usar fora dos testes:

```bash
php -S 127.0.0.1:8765 tests/mock/router.php
```

Com a variável `FRENET_MOCK_LOG` apontando para um arquivo, o mock grava ali cada `POST /shipping/quote` recebido, uma linha JSON por requisição.

## E2E

`tests/e2e/` monta uma loja OpenCart 4 limpa, com o zip oficial da versão e o tema padrão. Antes do Playwright, o `run.sh` grava no banco um cliente com endereço no Rio de Janeiro, o pagamento na entrega (Cash On Delivery) e as configurações da Frenet, e desliga o aceite dos termos no checkout: a 4.0.0.0 de fábrica pede o aceite de uma página que não existe e nenhum pedido fecha. O cliente entra na loja depois do login no admin: na 4.0.0.0 instalada na raiz, a loja grava o cookie de sessão com `path=//` e o navegador não o devolve; o cookie do admin, com `path=/`, mantém a sessão.

Há dois modos:

- **Instalação** (`run.sh <versão> <php> opencartfrenetv4.ocmod.zip`): envia o pacote em **Extensions → Installer** e instala, instala a Frenet em **Extensions → Extensions → Shipping**, confere o token e a versão na configuração, salva a altura mínima e o peso padrão como zero e confere que voltam a 2 cm e 1 kg, faz o checkout logado com o token `single-service` (a Frenet devolve um só serviço) e fecha o pedido. Depois, com tempo limite de 2 s, abre o checkout em seis cenários e confere o bloco Frenet e os outros fretes: `slow` (2 tentativas; a mensagem aparece em até 5,3 s, que são 2 × 2 s, mais 0,3 s entre as tentativas e 1 s de folga, contados da escolha do endereço até a resposta da cotação), `status-503` (3 tentativas), `status-401` (sem repetir), `empty` (nenhum serviço), `with-errors` (o serviço com `Error` some e o serviço sem prazo aparece sem dias) e `broken` (o arquivo `quote/parser.php` é tirado da loja para provocar um erro inesperado). Nos cenários de falha, a página não pode mostrar caminho de arquivo nem nome de classe. Os textos que o teste viu ficam em `checkout-<cenário>.json`. Em seguida, com 1 tentativa, testa a cache da cotação: no cenário `repeat`, o mesmo carrinho é cotado em duas visitas ao checkout e o mock recebe uma cotação só; no `failure`, com o token `flaky` (o mock falha nas cotações ímpares), a primeira cotação falha, a segunda chega à Frenet e a terceira sai da cache, então o mock recebe duas cotações e o `frenet.log` tem uma falha. Por fim, o `run.sh` cria cinco produtos a partir do produto 40 de exemplo e um cupom de 10% (`FRENET10`), e o teste confere a cotação que o mock recebeu em dois carrinhos: `mixed`, com 2 camisetas de R$ 100 em promoção por R$ 90 (SKU em `oc_product_code` ou em `oc_product.sku`, conforme a versão, e duas categorias), 1 e-book de R$ 50 sem envio e o cupom, que precisa chegar com só as camisetas, R$ 180 declarados e o cupom no `Coupom`; `units`, com um produto em lb e polegada, um em oz e mm e um sem peso nem medidas, que precisam chegar em kg e cm, com os mínimos; e `unknown`, com um produto de classe de peso e medida 0, que precisa chegar convertido da classe padrão da loja, com o produto no `frenet.log`. A cotação recebida fica em `quote-<cenário>.json`. No cenário `postcode`, o endereço do cliente fica com o CEP `2004`: o bloco Frenet pede um CEP válido e o mock não recebe nenhuma cotação. Depois, com o token `simulator`, testa o simulador: o bloco logo depois do formulário da camiseta, o visitante sem CEP preenchido, o CEP `2004` recusado embaixo do campo, os fretes de 2 camisetas, nenhum simulador no e-book, a quantidade abaixo do mínimo de outro produto, as opções obrigatórias do produto 42 de exemplo marcadas como no botão do carrinho, o 403 para `Origin` de outro site, o cliente logado com o CEP do endereço padrão e os mesmos fretes, e o checkout com as mesmas 2 camisetas mostrando os mesmos nomes e preços. O mock precisa receber 3 cotações iguais (visitante, cliente e checkout). Com o token `simulator-units`, a simulação do produto em lb e polegada e a do produto sem classes precisam chegar à Frenet em kg e cm, iguais aos itens do checkout. Numa variante da camiseta, com outro preço e outro peso (`master_id` 1001), a simulação e o checkout precisam mandar a mesma cotação, o que confere o produto mestre até a 4.1.0.3 e a própria variante na 4.1.0.4. Com o limite em 3, a quarta simulação do mesmo IP recebe 429 com `Retry-After` de até 60 s, a tabela guarda o hash do IP e o `frenet.log` grava um bloqueio. Com o simulador desligado, a configuração mostra o aviso de que a página do produto não cota (e o esconde ao religar o campo), a página aberta antes tira o bloco sem mensagem, a página aberta depois não mostra o bloco e a rota responde só `disabled`. Em seguida, com o token `virtual-fee` e a transferência bancária ligada (o pagamento na entrega exige envio), testa a taxa de produtos virtuais: ligada sem valor, a configuração recusa e marca o campo; com 4,90, salva, mostra 4.90, instala o total Frenet uma vez (o `run.sh` confere a extensão, o status, a posição do total de frete e as permissões do grupo do admin), e o total aparece em **Order Totals** com o link para a configuração da Frenet. No carrinho com a camiseta e o e-book, PAC e SEDEX saem sem a taxa (25,90 e 42,50), a confirmação mostra a linha da taxa uma vez, e o pedido grava o frete de 25,90 e a linha `frenet` de 4,90. No carrinho só com o e-book, a taxa aparece uma vez nos totais do carrinho e da confirmação, e o pedido fechado por transferência grava a linha `frenet` de 4,90 e nenhum frete. Um cupom de frete grátis (`FRETEGRATIS`, criado pelo `run.sh`) e o cupom de 10% mantêm a taxa do carrinho só com o e-book; no carrinho com a camiseta e o e-book, o cupom de frete grátis desconta no máximo o frete de 25,90 (da 4.0.0.0 à 4.0.1.1 o core não desconta o frete, porque guarda na sessão só o código dele), e o pedido grava a linha `frenet` de 4,90. Com a taxa desligada, nenhum dos dois carrinhos tem a taxa. Depois, com o token `packages` (o mock responde pelo peso, com o limite de 30 kg dos Correios), o `run.sh` cria um notebook de 15 kg, um saco de 4,5 kg e uma geladeira de 35 kg e testa a divisão em pacotes, limpando a cache de cotações antes de cada cenário. Com a divisão desligada, 3 notebooks (45 kg) saem só com a Jadlog. A configuração liga a divisão: peso 0 volta a 30 com aviso, quantidade em branco volta a 5000, e 40 kg salva com o aviso do limite dos Correios. Com a divisão ligada, o simulador e o checkout dos 3 notebooks mostram PAC $65.00 (soma dos pacotes de 30 e 15 kg), SEDEX $130.00 em 6 dias (o maior prazo) e Jadlog $95.00 do carrinho inteiro, nessa ordem; o mock recebe nos dois as cotações de 45, 30 e 15 kg, com o valor declarado de cada pacote, uma segunda visita ao checkout sai da cache, e o pedido fechado com o PAC grava o frete de 65,00. 13 sacos (58,5 kg) viram pacotes de 27, 27 e 4,5 kg; o último não tem PAC, então só SEDEX $177.00 e Jadlog aparecem, e os dois pacotes iguais são cotados uma vez. A geladeira, mais pesada que o pacote, faz o carrinho ser cotado inteiro, com o motivo no `frenet.log`. Com a quantidade máxima por linha em 2, o simulador recusa 3 notebooks sem chamar a Frenet e o checkout cota 2. Com o token `packages-msg`, os nomes dos fretes trazem o `Msg` da Frenet, e o PAC dividido junta os dos pacotes ("Área de risco; Entrega aos sábados"). Com o token `packages-busy`, o pacote de 15 kg recebe 429 nas 3 tentativas, os Correios saem do checkout e o `frenet.log` diz que o pacote 2 os tirou. Com o limite do simulador em 5, cada simulação de 45 kg conta 3 cotações, então a terceira recebe 429 e o mock recebe só 6. Por fim, o rastreio (`@tracking-order`): num pedido novo do cliente, com um código de afiliado em `order.tracking`, o editor de pedido novo não tem o painel; o link sem código, o link com `http://` e o código com espaço são recusados; o código e o link são salvos com **Notificar cliente**, o histórico recebe o comentário com `notify` 1 e a mesma situação, e o `getOrder()` do admin e da loja (pelo `frenet-e2e-order.php`, que carrega os eventos do banco como o `startup/event`) trazem as chaves com o `tracking` do afiliado intacto; **Minha conta** mostra o código e o link; trocar por um código sem link esvazia o link, e apagar o código remove os dois; um histórico recusado (resposta do `sale/order.call` trocada pelo Playwright) mantém o rastreio e avisa; com a extensão antifraude `ip` do core ligada e o IP do pedido na lista, um pedido em processamento continua em processamento; um usuário com acesso e modificação só em `sale/order` salva, e um só com acesso vê os campos sem botão e recebe a recusa no POST; sem forma de entrega, o painel só aparece enquanto há código; enviar o pacote de novo e abrir a configuração mantém o código; excluir o pedido pela lista apaga o rastreio. O `run.sh` confere o evento do simulador, os 7 eventos do rastreio (gatilho, ação com o separador da versão e status) e as tabelas depois da instalação e, no fim, desinstala a Frenet e confere que os eventos, as tabelas, o total Frenet, as configurações e as permissões do total foram apagados, e que o pedido 1, que tinha código, não mostra mais o painel nem as chaves.
- **Atualização** (`run.sh <versão> <php> opencartfrenetv4.ocmod.zip <1.0.0.zip>`): instala a versão 1.0.0 pelo Instalador com o token em `shipping_frenet_contrato_token`, copia o pacote novo sobre `extension/opencartfrenetv4/` como uma atualização por FTP, faz o checkout com o token antigo, fecha o pedido, confere que a página do produto ainda não tem o simulador (o evento não existe) e abre a configuração, que mostra o token na chave nova e registra os eventos; aí o simulador aparece e cota, e o pedido 1 salva o rastreio pelo painel (`@tracking-upgrade`).

A cotação com o mesmo token e o mesmo carrinho sai da cache por 10 minutos, também no E2E. Por isso, um cenário novo que confere o que o mock recebeu precisa de um token ou de um carrinho que nenhum cenário anterior da mesma instalação usou.

O teste falha com qualquer erro de JavaScript ou resposta 5xx. Depois do Playwright, o `run.sh` confere que o pedido 1 tem o código `frenet.*` e o nome do serviço, que o token está em `shipping_frenet_token` e nenhuma chave da 1.0.0 sobrou, que o mock recebeu a cotação com o token, `PlatformName` `OpenCart4` e o `User-Agent` com as versões, que a biblioteca carrega pelo autoloader do próprio OpenCart com o token mascarado no `frenet.log`, e que o `error.log` da loja não tem nenhuma linha da Frenet. Na instalação, confere também no `frenet.log` as tentativas de cada cenário de falha, que o 401 não foi repetido, o `Message` da cotação vazia, o `Msg` do serviço com erro e o erro inesperado com a classe, o local e a requisição.

A loja é instalada pelo `install/cli_install.php` do OpenCart, menos a 4.0.0.0: o instalador de linha de comando dessa versão não funciona (falta a constante `APPLICATION`), e o `run.sh` usa o instalador web.

O `compose.yml` sobe o MariaDB, o OpenCart com a versão de PHP pedida, o mock da Frenet e um nginx com o nome `api.frenet.com.br`, que atende o mock por HTTPS com um certificado de uma CA criada a cada execução e confiada só no container da loja.

O CI roda o E2E em 7 versões: a instalação no menor e no maior PHP que cada uma aceita, e a atualização no maior. O pacote da 1.0.0 é gerado do commit publicado na `main` (`PUBLISHED_COMMIT` no workflow).

| OpenCart | Instalação | Atualização |
| --- | --- | --- |
| 4.0.0.0 | PHP 8.0 e 8.1 | PHP 8.1 |
| 4.0.1.1 | PHP 8.0 e 8.1 | PHP 8.1 |
| 4.0.2.0 | PHP 8.0 e 8.3 | PHP 8.3 |
| 4.0.2.3 | PHP 8.0 e 8.3 | PHP 8.3 |
| 4.1.0.0 | PHP 8.0 e 8.4 | PHP 8.4 |
| 4.1.0.3 | PHP 8.0 e 8.4 | PHP 8.4 |
| 4.1.0.4 | PHP 8.1 e 8.5 | PHP 8.5 |

As capturas (instalador, configuração, frete no checkout e pedido no admin), os logs da loja e as cotações recebidas pelo mock ficam nos artefatos `e2e-<modo>-<versão>-php<versão>` da execução; vídeo e trace só quando o teste falha. O teste espera pela tela com localizadores e asserções do Playwright (`expect(...).toBeVisible()`), sem `networkidle` nem esperas fixas.

Para rodar na máquina, com o Docker:

```bash
git archive --format=zip --output=opencartfrenetv4.ocmod.zip HEAD install.json admin catalog system
tests/e2e/run.sh 4.1.0.4 8.1 opencartfrenetv4.ocmod.zip
git archive --format=zip --output=previous.ocmod.zip 3ae7a7befc82ef1a16285703699f249f612de99a install.json admin catalog
tests/e2e/run.sh 4.1.0.4 8.5 opencartfrenetv4.ocmod.zip previous.ocmod.zip
```

O `run.sh` usa o Playwright de `tests/e2e/node_modules` quando há Node na máquina e, sem ele, a imagem `mcr.microsoft.com/playwright` da mesma versão do `package.json`. A loja responde em `http://localhost:8080` (mude com `E2E_PORT`) e é apagada no fim; com `E2E_KEEP=1`, ela continua de pé para investigar. Os resultados ficam em `tests/e2e/.work/artifacts/<versão>-php<versão>-<modo>`.

## Actions do CI

As actions dos workflows são fixadas pelo hash completo do commit, com a versão em comentário (`actions/checkout@<hash> # v7.0.1`), como recomenda o [guia de segurança do GitHub Actions](https://docs.github.com/en/actions/reference/security/secure-use): uma tag pode ser movida para outro commit, o hash não. O Dependabot (`.github/dependabot.yml`) procura versões novas uma vez por semana e, só quando há alguma, abre um PR para a `3.0-develop` com todas juntas, atualizando hash e comentário. Ao adicionar uma action, use o mesmo formato.

## Branches e commits

- `main`: só recebe versões publicadas.
- `3.0-develop`: integração; cada demanda entra aqui por PR.
- Uma branch por demanda, a partir da `3.0-develop`, com o número da issue do roadmap (ex.: `feature/1116-base-tecnica`).
- Commits em inglês com gitmoji, uma responsabilidade por commit (ex.: `:sparkles: feat: add the cURL transport for the Frenet API`).
