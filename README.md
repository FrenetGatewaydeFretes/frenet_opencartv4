![Frenet_logo_painel.png](https://painel.frenet.com.br/Content/images/Frenet_logo_painel.png)
# [Frenet - Gateway de fretes para e-commerce](http://www.www.frenet.com.br) #

## -- Módulo Frenet para Opencart -- ##

### Links ###
* [Painel Administrativo](https://painel.frenet.com.br)
* [Central de Ajuda](https://frenet.zendesk.com/)
* [Loja de Aplicativos Opencart](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=26072)

Painel admistrativo
------------------------------------

Primeiramente você deve se cadastrar no painel administrativo do Frenet para obter uma chave de acesso para ser utilizada no módulo.
https://painel.frenet.com.br/

Instalação
------------------------

1 - Instale o módulo pelo admin (Extensões -> Instalador).<br /> 
2 - Configure as opções do módulo Frenet (Extensões -> Fretes).

Configuração
---------------------------
1 - CEP de Origem: Informe o CEP do local de origem das cotações de frete<br />;
2 - Mensagem que exibe o prazo de entrega: Caso seja informada sistema irá montar uma mensagem amigavél ao usuário substituindo o %s e o %d respectivamente por método de entrega e quantidade de dias. Ex: %s - Em média %d dia(s)<br />;
3 - Chave de acesso - Token: Token de acesso ao cotador REST da Frenet (acesse o painel administrativo, em Dados Cadastrais, obtenha esta informação<br />;
4 - Situação: Habilite o módulo para utilizá-lo<br />;
5 - Posição: Indicar em qual posição o resultado da Frenet deve ser exibido.

Rastreio do pedido
---------------------------

O código e o link de rastreio da entrega são informados à mão, na tela do pedido no admin. Eles aparecem para o cliente e nos dados do pedido, para ERPs e outros sistemas integrados à loja.

1. Em **Vendas → Pedidos**, abra o pedido.
2. No painel **Rastreio Frenet**, acima do histórico do pedido, preencha o **Código de rastreio Frenet** e, se tiver, o **Link de rastreio**.
3. Marque **Notificar cliente** para mandar ao cliente o e-mail de atualização do pedido com o código, como no histórico do OpenCart.
4. Clique em **Salvar rastreio**.

Regras:

* **Código:** só letras e números, sem espaços, até 50 caracteres. Exemplo: `AA123456789BR`.
* **Link:** opcional, precisa começar com `https://` e ter até 255 caracteres. Só pode ser salvo com um código.
* **Para trocar**, edite os campos e salve de novo. **Para remover**, apague o código e salve: o código e o link são removidos.
* Cada vez que o rastreio é salvo, o histórico do pedido recebe o código (e o link), ou o aviso de que ele foi removido, no idioma do pedido. O link vai para o histórico e para o e-mail ao cliente como foi digitado, mesmo com `&` no endereço. A situação do pedido não muda, nem por uma extensão antifraude ativa.
* O painel aparece nos pedidos com forma de entrega. Num pedido sem entrega, ele só aparece se o pedido já tiver um código, para que o código possa ser removido.
* Só quem tem permissão de **modificar** pedidos (**Vendas → Pedidos**) salva o rastreio. Quem só tem acesso vê os campos sem poder editar.
* O cliente vê o código, com o link **Acompanhar a entrega** quando houver, em **Minha conta → Histórico de pedidos**, ao abrir o pedido.

**Para ERPs e integrações:** o `getOrder()` dos models de pedido do admin (`sale/order`) e da loja (`checkout/order`) traz as chaves `frenet_tracking_code` e `frenet_tracking_url`, com os mesmos nomes dos módulos da Frenet para WooCommerce e Magento 2. Sem código salvo, as chaves não aparecem, e o resto do pedido não muda. Quem lê direto do banco encontra o código na tabela `oc_frenet_order` (com o prefixo da loja), pelo `order_id`. A coluna `tracking` da tabela `oc_order` não é usada: ela guarda o código de afiliado do OpenCart.

O código ainda não vem da Frenet sozinho: ele é preenchido à mão até a geração de etiquetas da Frenet chegar ao módulo. Excluir um pedido apaga o rastreio dele. Desinstalar a Frenet apaga a tabela do rastreio; atualizar o módulo mantém os códigos salvos. Depois de atualizar o módulo copiando os arquivos, abra a configuração da Frenet uma vez: é ela que registra os eventos `frenet_tracking_*` e cria a tabela.

**O rastreio foi salvo, mas o histórico do pedido não.** O aviso do painel mostra o motivo que o OpenCart deu. Na 4.1, o histórico usa o usuário da API da loja, como o botão de histórico do próprio OpenCart: confira em **Sistema → Configurações → Editar loja → Opção** que o **Usuário da API** está escolhido e ativo, e salve o rastreio de novo.

Observações
---------------------------
* Para o correto funcionamento do módulo é essencial o cadastro correto das dimensões e pesos do produtos e CEP de origem.
