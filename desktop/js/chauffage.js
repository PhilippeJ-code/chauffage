/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

var CHAUFFAGE_SYSTEM_CMDS = [
  'consigne',
  'thermostat',
  'status',
  'status_on',
  'status_off',
  'temperature',
  'extTemperature',
  'mode',
  'nextOnDate',
  'secondsPerDegree',
  'heatingTime',
  'openingState',
  'sensorAlert'
];

var CHAUFFAGE_ACTION_GROUPS = ['csg_on', 'csg_off', 'chf_oui', 'chf_non'];

function executeInlineScripts(container) {
  if (!container) {
    return;
  }
  const scripts = container.querySelectorAll('script');
  scripts.forEach((script) => {
    const newScript = document.createElement('script');
    newScript.text = script.text;
    document.body.appendChild(newScript);
    newScript.remove();
    script.remove();
  });
}

function insertValueInInput(inputEl, text) {
  if (!inputEl) {
    return;
  }
  if (inputEl.getAttribute('data-concat') === '1') {
    if (typeof inputEl.insertAtCursor === 'function') {
      inputEl.insertAtCursor(text);
    } else {
      const start = inputEl.selectionStart ?? inputEl.value.length;
      const end = inputEl.selectionEnd ?? inputEl.value.length;
      inputEl.value = inputEl.value.slice(0, start) + text + inputEl.value.slice(end);
    }
  } else {
    inputEl.value = text;
  }
}

function reloadActionOptions(row, cmdValue) {
  const optionsContainer = row ? row.querySelector('.actionOptions') : null;
  if (!optionsContainer) {
    return;
  }
  const trimmed = (cmdValue || '').trim();
  if (trimmed === '') {
    optionsContainer.innerHTML = '';
    return;
  }
  jeedom.cmd.displayActionOption(trimmed, '', (html) => {
    optionsContainer.innerHTML = html;
    executeInlineScripts(optionsContainer);
  });
}

function initSortableActionLists() {
  if (typeof Sortable === 'undefined') {
    return;
  }
  CHAUFFAGE_ACTION_GROUPS.forEach((group) => {
    const container = document.getElementById('div_' + group);
    if (container && !container.dataset.sortableInit) {
      container.dataset.sortableInit = '1';
      Sortable.create(container, {
        handle: '.bt_sortable',
        draggable: '.' + group,
        animation: 150
      });
    }
  });
}

// Délégation des événements sur le conteneur du plugin (recréé à chaque navigation SPA Jeedom)
(() => {
  const rootContainer = document.querySelector('#div_pageContainer .row-overflow') || document.querySelector('.row-overflow');
  if (!rootContainer) {
    return;
  }

  initSortableActionLists();

  rootContainer.addEventListener('click', (event) => {
    const healthBtn = event.target.closest('#bt_healthChauffage');
    if (healthBtn) {
      if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
        jeeDialog.dialog({
          id: 'md_healthChauffage',
          title: '{{Santé Chauffage}}',
          contentUrl: 'index.php?v=d&plugin=chauffage&modal=health'
        });
      } else if (typeof $ !== 'undefined') {
        $('#md_modal').dialog({ title: '{{Santé Chauffage}}' });
        $('#md_modal').load('index.php?v=d&plugin=chauffage&modal=health').dialog('open');
      }
      return;
    }

    const resetLearnBtn = event.target.closest('#bt_resetLearning');
    if (resetLearnBtn) {
      const idInput = document.querySelector('.eqLogicAttr[data-l1key="id"]');
      const eqLogicId = idInput ? (typeof idInput.jeeValue === 'function' ? idInput.jeeValue() : idInput.value) : '';
      if (!eqLogicId) {
        jeedomUtils.showAlert({ message: '{{Veuillez sauvegarder l\'équipement avant de réinitialiser l\'apprentissage.}}', level: 'warning' });
        return;
      }
      const doReset = () => {
        const ajaxOptions = {
          type: 'POST',
          url: 'plugins/chauffage/core/ajax/chauffage.ajax.php',
          data: {
            action: 'resetLearning',
            id: eqLogicId
          },
          dataType: 'json',
          error: function (request, status, error) {
            handleAjaxError(request, status, error);
          },
          success: function (data) {
            if (data.state !== 'ok') {
              jeedomUtils.showAlert({ message: data.result || '{{Erreur lors de la réinitialisation}}', level: 'danger' });
              return;
            }
            const inertieInput = document.querySelector('.eqLogicAttr[data-l1key="configuration"][data-l2key="temps_inertie"]');
            if (inertieInput) {
              inertieInput.value = '0';
            }
            jeedomUtils.showAlert({ message: '{{Historique d\'apprentissage réinitialisé avec succès.}}', level: 'success' });
          }
        };
        if (typeof domUtils !== 'undefined' && typeof domUtils.ajax === 'function') {
          domUtils.ajax(ajaxOptions);
        } else if (typeof $ !== 'undefined') {
          $.ajax(ajaxOptions);
        }
      };

      if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.confirm === 'function') {
        jeeDialog.confirm('{{Voulez-vous vraiment réinitialiser l\'historique d\'apprentissage et le temps d\'inertie de cet équipement ?}}', (result) => {
          if (result) {
            doReset();
          }
        });
      } else if (window.confirm('{{Voulez-vous vraiment réinitialiser l\'historique d\'apprentissage et le temps d\'inertie de cet équipement ?}}')) {
        doReset();
      }
      return;
    }

    const addBtn = event.target.closest('.addAction');
    if (addBtn) {
      addAction({}, addBtn.getAttribute('data-type'));
      return;
    }

    const removeBtn = event.target.closest('.bt_removeAction');
    if (removeBtn) {
      const type = removeBtn.getAttribute('data-type');
      const row = removeBtn.closest('.' + type);
      if (row) {
        row.remove();
      }
      return;
    }

    const selectActionBtn = event.target.closest('.listCmdAction');
    if (selectActionBtn) {
      const type = selectActionBtn.getAttribute('data-type');
      const row = selectActionBtn.closest('.' + type);
      if (!row) {
        return;
      }
      const cmdInput = row.querySelector('.expressionAttr[data-l1key=cmd]');
      jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, (result) => {
        if (cmdInput) {
          cmdInput.value = result.human;
        }
        reloadActionOptions(row, result.human);
      });
      return;
    }

    const selectInfoBtn = event.target.closest('.listCmdInfo');
    if (selectInfoBtn) {
      const formGroup = selectInfoBtn.closest('.form-group');
      const inputEl = formGroup ? formGroup.querySelector('.eqLogicAttr') : null;
      jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, (result) => {
        insertValueInInput(inputEl, result.human);
      });
      return;
    }

    const addOpeningBtn = event.target.closest('.addOpening');
    if (addOpeningBtn) {
      addOpening({});
      return;
    }

    const removeOpeningBtn = event.target.closest('.bt_removeOpening');
    if (removeOpeningBtn) {
      const row = removeOpeningBtn.closest('.ouverture');
      if (row) {
        row.remove();
      }
      return;
    }

    const selectOpeningBtn = event.target.closest('.listCmdOpening');
    if (selectOpeningBtn) {
      const row = selectOpeningBtn.closest('.ouverture');
      const cmdInput = row ? row.querySelector('.expressionAttr[data-l1key=cmd]') : null;
      jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'binary' } }, (result) => {
        if (cmdInput) {
          cmdInput.value = result.human;
        }
      });
    }
  });

  // Rechargement des options si la commande d'action est saisie ou collée manuellement
  rootContainer.addEventListener('change', (event) => {
    const cmdInput = event.target.closest('.expressionAttr[data-l1key="cmd"].cmdAction');
    if (!cmdInput) {
      return;
    }
    const type = cmdInput.getAttribute('data-type');
    const row = type ? cmdInput.closest('.' + type) : null;
    if (row) {
      reloadActionOptions(row, cmdInput.value);
    }
  });
})();

// Ajout d'une commande dans le tableau
function addCmdToTable(_cmd) {
  const tableCmd = document.getElementById('table_cmd');
  if (tableCmd === null) {
    return;
  }
  if (document.querySelector('#table_cmd thead') === null) {
    let table = '<thead>';
    table += '<tr>';
    table += '<th>{{Id}}</th>';
    table += '<th>{{Nom}}</th>';
    table += '<th>{{Type}}</th>';
    table += '<th>{{Paramètres}}</th>';
    table += '<th>{{Etat}}</th>';
    table += '<th>{{Action}}</th>';
    table += '</tr>';
    table += '</thead>';
    table += '<tbody>';
    table += '</tbody>';
    tableCmd.insertAdjacentHTML('beforeend', table);
  }
  if (!isset(_cmd)) {
    _cmd = { configuration: {} };
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {};
  }

  const isSystemCmd = Boolean(_cmd.logicalId && CHAUFFAGE_SYSTEM_CMDS.indexOf(_cmd.logicalId) !== -1);

  let tr = '';
  tr += '<td style="min-width:50px;width:70px;">';
  tr += '<span class="cmdAttr" data-l1key="id"></span>';
  tr += '</td>';
  tr += '<td>';
  tr += '<div class="row">';
  tr += '<div class="col-sm-6">';
  tr += '<a class="cmdAction btn btn-default btn-sm" data-l1key="chooseIcon"><i class="fa fa-flag"></i> {{Icône}}</a>';
  tr += '<span class="cmdAttr" data-l1key="display" data-l2key="icon" style="margin-left : 10px;"></span>';
  tr += '</div>';
  tr += '<div class="col-sm-6">';
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="name">';
  tr += '</div>';
  tr += '</div>';
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display : none;margin-top : 5px;" title="{{La valeur de la commande vaut par défaut la commande}}">';
  tr += '<option value="">{{Aucune}}</option>';
  tr += '</select>';
  tr += '</td>';
  tr += '<td>';
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
  tr += '</td>';
  tr += '<td>';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;display:inline-block;">';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;display:inline-block;">';
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;display:inline-block;margin-left:2px;">';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="listValue" placeholder="{{Liste de valeur|texte séparé par ;}}" title="{{Liste}}">';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isVisible" checked/>{{Afficher}}</label></span> ';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isHistorized" checked/>{{Historiser}}</label></span> ';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label></span> ';
  tr += '</td>';
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>';
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fa fa-rss"></i> {{Tester}}</a>';
  }
  if (!isSystemCmd) {
    tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove"></i>';
  }
  tr += '</td>';

  const newRow = document.createElement('tr');
  newRow.innerHTML = tr;
  newRow.addClass('cmd');
  newRow.setAttribute('data-cmd_id', init(_cmd.id));
  tableCmd.querySelector('tbody').appendChild(newRow);

  jeedom.eqLogic.buildSelectCmd({
    id: document.querySelector('.eqLogicAttr[data-l1key="id"]').jeeValue(),
    filter: { type: 'info' },
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' });
    },
    success: function (result) {
      newRow.querySelector('.cmdAttr[data-l1key="value"]').insertAdjacentHTML('beforeend', result);
      newRow.setJeeValues(_cmd, '.cmdAttr');
      jeedom.cmd.changeType(newRow, init(_cmd.subType));
      if (isSystemCmd) {
        newRow.querySelectorAll('.type select, .subType select').forEach((sel) => {
          sel.disabled = true;
        });
      }
    }
  });
}

// Ajout d'une action configurée
function addAction(_action, _type) {
  if (!isset(_action)) {
    _action = {};
  }
  if (!isset(_action.options)) {
    _action.options = {};
  }

  const container = document.getElementById('div_' + _type);
  if (!container) {
    return;
  }

  const row = document.createElement('div');
  row.className = _type;
  row.innerHTML =
    '<div class="form-group">' +
      '<label class="col-sm-1 control-label"><i class="fas fa-arrows-alt-v bt_sortable cursor" title="{{Déplacer}}" style="margin-right:6px;"></i>{{Action}}</label>' +
      '<div class="col-sm-3">' +
        '<div class="input-group">' +
          '<span class="input-group-btn">' +
            '<a class="btn btn-default bt_removeAction roundedLeft" data-type="' + _type + '"><i class="fas fa-minus-circle"></i></a>' +
          '</span>' +
          '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="' + _type + '" />' +
          '<span class="input-group-btn">' +
            '<a class="btn btn-default listCmdAction roundedRight" data-type="' + _type + '"><i class="fas fa-list-alt"></i></a>' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="col-sm-4 actionOptions"></div>' +
    '</div>';

  container.appendChild(row);
  row.setJeeValues(_action, '.expressionAttr');

  const cmdVal = init(_action.cmd, '');
  if (cmdVal !== '') {
    jeedom.cmd.displayActionOption(cmdVal, _action.options, (html) => {
      const optionsContainer = row.querySelector('.actionOptions');
      if (optionsContainer) {
        optionsContainer.innerHTML = html;
        executeInlineScripts(optionsContainer);
        row.setJeeValues(_action, '.expressionAttr');
      }
    });
  }
}

// Ajout d'un capteur d'ouverture
function addOpening(_opening) {
  if (!isset(_opening)) {
    _opening = {};
  }

  const container = document.getElementById('div_ouvertures');
  if (!container) {
    return;
  }

  const row = document.createElement('div');
  row.className = 'ouverture';
  row.innerHTML =
    '<div class="form-group">' +
      '<label class="col-sm-2 control-label">{{Ouverture}}</label>' +
      '<div class="col-sm-4">' +
        '<div class="input-group">' +
          '<span class="input-group-btn">' +
            '<a class="btn btn-default bt_removeOpening roundedLeft"><i class="fas fa-minus-circle"></i></a>' +
          '</span>' +
          '<input class="expressionAttr form-control" data-l1key="cmd" />' +
          '<span class="input-group-btn">' +
            '<a class="btn btn-default listCmdOpening roundedRight"><i class="fas fa-list-alt"></i></a>' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="col-sm-3">' +
        '<label class="checkbox-inline"><input type="checkbox" class="expressionAttr" data-l1key="invert" />{{Inverser (0 = ouvert)}}</label>' +
      '</div>' +
    '</div>';

  container.appendChild(row);
  row.setJeeValues(_opening, '.expressionAttr');
}

function saveEqLogic(_eqLogic) {
  if (!isset(_eqLogic.configuration)) {
    _eqLogic.configuration = {};
  }

  CHAUFFAGE_ACTION_GROUPS.forEach((group) => {
    _eqLogic.configuration[group + '_conf'] = document
      .querySelectorAll('#div_' + group + ' .' + group)
      .getJeeValues('.expressionAttr');
  });

  _eqLogic.configuration.ouvertures_conf = document
    .querySelectorAll('#div_ouvertures .ouverture')
    .getJeeValues('.expressionAttr');

  return _eqLogic;
}

function printEqLogic(_eqLogic) {
  CHAUFFAGE_ACTION_GROUPS.forEach((group) => {
    const container = document.getElementById('div_' + group);
    if (container) {
      container.innerHTML = '';
    }
    const list = isset(_eqLogic.configuration) ? _eqLogic.configuration[group + '_conf'] : null;
    if (Array.isArray(list)) {
      list.forEach((action) => {
        addAction(action, group);
      });
    }
  });

  const openingsContainer = document.getElementById('div_ouvertures');
  if (openingsContainer) {
    openingsContainer.innerHTML = '';
  }
  const openings = isset(_eqLogic.configuration) ? _eqLogic.configuration.ouvertures_conf : null;
  if (Array.isArray(openings)) {
    openings.forEach((opening) => {
      addOpening(opening);
    });
  }
}
