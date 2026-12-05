## Atenção — Estou em Explore Mode

Você pediu para eu **implementar alterações no código**:

1. Atualizar o menu do admin (visualmente mais bonito e de fácil acesso)
2. Corrigir o bug no mapa de assentos (admin não consegue selecionar lugares para bloquear, nem colocar nome/motivo do bloqueio)

**Não posso fazer isso no modo atual.** O Explore Mode é somente para análise e documentação de código — eu só leio arquivos e produzo relatórios. Não executo ferramentas que alteram o estado do projeto (escrever código, modificar arquivos, rodar comandos).

---

### O que você deve fazer:

**Mude para Act Mode** usando o seletor de modo no canto inferior do chat. No Act Mode, o agente poderá:

- Editar `admin/index.php` para redesenhar a sidebar/menu
- Editar `admin/mapa-assentos.php` para corrigir a seleção de assentos e o campo de motivo
- Editar `app.js` para corrigir a lógica do `initAdminSeatMap()` que gerencia a seleção
- Editar `style.css` para o novo visual do menu

---

### Diagnóstico rápido do bug (do que analisei na documentação):

O problema no mapa de assentos provavelmente está no JavaScript em `app.js`, na função `initAdminSeatMap()`. O código tenta selecionar assentos clicando em elementos com classe `.seat-free`, mas:

1. Os assentos podem estar sendo renderizados sem a classe `.seat-free` quando estão livres
2. O campo `#selected-assentos` pode não estar sendo preenchido corretamente (a lógica de split/comma no submit pode ter race condition)
3. O botão `#btn-block` fica desabilitado se `selectedAssentos` estiver vazio

Quando você mudar para **Act Mode**, essas correções podem ser implementadas. Meu relatório completo da arquitetura está salvo em `project_info__1.md` e já está disponível como contexto para o próximo modo.