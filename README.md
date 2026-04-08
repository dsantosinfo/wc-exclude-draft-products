# WooCommerce Exclude Draft Products

Adiciona um botão na administração do WooCommerce para excluir em lote todos os produtos com status de **rascunho (draft)** e suas imagens associadas que não estão em uso.

## 📋 Funcionalidades

- ✅ Botão dedicado na tela de listagem de produtos
- ✅ **Processamento em lotes via AJAX** — evita timeout com grandes volumes
- ✅ Verificação inteligente de **imagens órfãs** (só exclui se não estiver em uso)
- ✅ Opção de **exclusão permanente** ou envio para **lixeira**
- ✅ **Logging completo** de todas as exclusões
- ✅ Feedback visual em tempo real do progresso
- ✅ **Hook customizável** para extensões (`wc_exclude_draft_products_after_delete`)
- ✅ Página de configurações em **Produtos → Excluir Rascunhos**

## 🚀 Instalação

### Método 1: Upload Manual

1. Baixe o ZIP do repositório
2. Acesse **Painel → Plugins → Adicionar Novo → Enviar Plugin**
3. Envie o arquivo ZIP e clique em **Ativar Agora**

### Método 2: via Git

```bash
cd wp-content/plugins/
git clone https://github.com/dsantosinfo/wc-exclude-draft-products.git
```

Depois ative o plugin em **Painel → Plugins**.

## 📋 Requisitos

| Requisito | Versão Mínima |
|-----------|--------------|
| WordPress | 5.9+ |
| PHP | 7.4+ |
| WooCommerce | Ativo |

## ⚙️ Configurações

Acesse **Produtos → Excluir Rascunhos** no menu do admin.

| Configuração | Descrição | Padrão |
|--------------|-----------|--------|
| **Exclusão permanente** | Se marcado, exclui definitivamente. Se desmarcado, envia para lixeira. | ✅ Sim |
| **Tamanho do lote** | Quantidade de produtos processados por vez (5-100). Reduza se houver timeout. | 20 |
| **Habilitar logging** | Salva detalhes das exclusões para auditoria. | ✅ Sim |

## 🔧 Como Usar

1. Acesse **Produtos → Todos os Produtos**
2. Se houver produtos em rascunho, o botão **"Excluir X Rascunho(s)"** aparecerá no topo da tabela
3. Clique no botão e confirme a ação
4. Acompanhe o progresso em tempo real
5. Ao finalizar, a página recarrega automaticamente

## 🧑‍💻 Hooks Disponíveis

### Action: `wc_exclude_draft_products_after_delete`

Disparado quando o processamento em lotes é concluído.

```php
add_action( 'wc_exclude_draft_products_after_delete', 'minha_funcao_custom', 10, 3 );
function minha_funcao_custom( $deleted, $images_rm, $log_entries ) {
    // $deleted     — Quantidade de produtos excluídos
    // $images_rm   — Quantidade de imagens removidas
    // $log_entries — Array detalhado com logs de cada exclusão
}
```

### Funções Úteis

```php
// Retorna quantidade de produtos em rascunho
$count = wc_exclude_draft_products_get_count();

// Verifica se imagem está órfã
$is_orphaned = wc_exclude_draft_products_is_image_orphaned( $image_id );

// Obtém opções do plugin
$options = wc_exclude_draft_products_get_options();
```

## 📁 Estrutura de Arquivos

```
wc-exclude-draft-products/
├── wc-exclude-draft-products.php   # Plugin principal
├── wc-exclude-draft-products.js    # Script AJAX para processamento em lotes
└── README.md                       # Este arquivo
```

## 🔒 Segurança

- ✅ **Nonce verification** em todas as requisições AJAX
- ✅ **Verificação de permissões** (`current_user_can( 'delete_products' )`)
- ✅ **Sanitização** de inputs e outputs
- ✅ **Sem acesso direto** a arquivos (protegido por `ABSPATH` check)

## 📝 Logs

Os logs de exclusão são salvos em:

- **Option do WordPress:** `wc_exclude_draft_products_logs` (visível na página de configurações)
- **error_log do PHP:** Para auditoria server-side

Cada log contém: timestamp, usuário ID, quantidade excluída, imagens removidas e tipo de exclusão.

## 🤝 Contribuindo

1. Faça um **Fork** do repositório
2. Crie uma branch para sua feature (`git checkout -b feature/AmazingFeature`)
3. Commit suas mudanças (`git commit -m 'Add: AmazingFeature'`)
4. Push para a branch (`git push origin feature/AmazingFeature`)
5. Abra um **Pull Request**

## 📄 Licença

Distribuído sob a licença **GPL v2 ou posterior**. Veja `LICENSE` para mais informações.

## 👤 Autor

**DSantos Info**

- GitHub: [dsantosinfo](https://github.com/dsantosinfo)
- Plugin URI: <https://github.com/dsantosinfo/wc-exclude-draft-products>

## 🐛 Reportando Bugs

Se encontrou um bug, por favor abra uma **Issue** no repositório com:

- Descrição do problema
- Passos para reproduzir
- Comportamento esperado
- Versões do WordPress, PHP e WooCommerce

---

Feito com ❤️ para a comunidade WordPress/WooCommerce.
