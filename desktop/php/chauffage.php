<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$plugin = plugin::byId('chauffage');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
  <div class="col-xs-12 eqLogicThumbnailDisplay">
    <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
    <div class="eqLogicThumbnailContainer">
      <div class="cursor eqLogicAction logoPrimary" data-action="add">
        <i class="fas fa-plus-circle"></i>
        <br>
        <span>{{Ajouter}}</span>
      </div>
      <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
        <i class="fas fa-wrench"></i>
        <br>
        <span>{{Configuration}}</span>
      </div>
      <div class="cursor logoSecondary" id="bt_healthChauffage">
        <i class="fas fa-medkit"></i>
        <br>
        <span>{{Santé}}</span>
      </div>
    </div>
    <legend><i class="fas fa-table"></i> {{Mes équipements}}</legend>
    <input class="form-control" placeholder="{{Rechercher}}" id="in_searchEqlogic" />
    <div class="eqLogicThumbnailContainer">
      <?php
      foreach ($eqLogics as $eqLogic) {
          $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
          echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
          echo '<img src="' . $plugin->getPathImgIcon() . '"/>';
          echo '<br>';
          echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
          echo '</div>';
      }
      ?>
    </div>
  </div>

  <div class="col-xs-12 eqLogic" style="display: none;">
    <div class="input-group pull-right" style="display:inline-flex">
      <span class="input-group-btn">
        <a class="btn btn-default btn-sm eqLogicAction roundedLeft" data-action="configure"><i class="fa fa-cogs"></i> {{Configuration avancée}}</a><a class="btn btn-default btn-sm eqLogicAction" data-action="copy"><i class="fas fa-copy"></i> {{Dupliquer}}</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a><a class="btn btn-danger btn-sm eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
      </span>
    </div>
    <ul class="nav nav-tabs" role="tablist">
      <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fa fa-arrow-circle-left"></i></a></li>
      <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
      <li role="presentation"><a href="#consignestab" role="tab" data-toggle="tab"><i class="fa fa-list-alt"></i> {{Consignes}}</a></li>
      <li role="presentation"><a href="#chauffagetab" role="tab" data-toggle="tab"><i class="fas fa-fire"></i> {{Chauffage}}</a></li>
      <li role="presentation"><a href="#ouverturestab" role="tab" data-toggle="tab"><i class="fas fa-door-open"></i> {{Ouvertures}}</a></li>
      <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fa fa-list-alt"></i> {{Commandes}}</a></li>
    </ul>
    <div class="tab-content" style="height:calc(100% - 50px);overflow:auto;overflow-x: hidden;">
      <div role="tabpanel" class="tab-pane active" id="eqlogictab">
        <br/>
        <form class="form-horizontal">
          <fieldset>
            <legend><i class="fas fa-wrench"></i> {{Général}}</legend>
            <div class="form-group">
              <label class="col-sm-3 control-label">{{Nom de l'équipement}}</label>
              <div class="col-sm-3">
                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display : none;" />
                <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}" />
              </div>
            </div>
            <div class="form-group">
              <label class="col-sm-3 control-label">{{Objet parent}}</label>
              <div class="col-sm-3">
                <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                  <option value="">{{Aucun}}</option>
                  <?php
                  $options = '';
                  foreach (jeeObject::buildTree(null, false) as $object) {
                      $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                  }
                  echo $options;
                  ?>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label class="col-sm-3 control-label">{{Catégorie}}</label>
              <div class="col-sm-9">
                <?php
                foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                    echo '<label class="checkbox-inline">';
                    echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" />' . $value['name'];
                    echo '</label>';
                }
                ?>
              </div>
            </div>
            <div class="form-group">
              <label class="col-sm-3 control-label"></label>
              <div class="col-sm-9">
                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Activer}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="show_heating_time" checked />{{Afficher temps de chauffe sur le widget}}</label>
              </div>
            </div>
          </fieldset>
        </form>
      </div>

      <!-- Onglet Consignes -->
      <div role="tabpanel" class="tab-pane" id="consignestab">
        <form class="form-horizontal">
          <fieldset>
            <br /><br />

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Consigne min (°C)}}</label>
              <div class="col-sm-2">
                <input type="number" step="0.5" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="consigne_min" placeholder="10" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Consigne max (°C)}}</label>
              <div class="col-sm-2">
                <input type="number" step="0.5" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="consigne_max" placeholder="30" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Pas de consigne (°C)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Incrément utilisé par les boutons + et - du widget (0.5 par défaut)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="0.1" min="0.1" max="5" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="step_consigne" placeholder="0.5" />
              </div>
            </div>

            <div>
              <legend>
                {{Actions au passage en On}}
                <a class="btn btn-primary btn-xs pull-right addAction" data-type="csg_on"
                  style="position: relative; top : 5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
              </legend>
              <div id="div_csg_on"></div>
            </div>
          </fieldset>
        </form>

        <form class="form-horizontal">
          <fieldset>
            <div>
              <legend>
                {{Actions au passage en Off}}
                <a class="btn btn-primary btn-xs pull-right addAction" data-type="csg_off"
                  style="position: relative; top : 5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
              </legend>
              <div id="div_csg_off"></div>
            </div>
          </fieldset>
        </form>
      </div>

      <!-- Onglet Chauffage -->
      <div role="tabpanel" class="tab-pane" id="chauffagetab">
        <form class="form-horizontal">
          <fieldset>
            <br /><br />

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Température intérieure}}</label>
              <div class="col-sm-4">
                <div class="input-group">
                  <input type="text" class="eqLogicAttr form-control tooltips roundedLeft" data-l1key="configuration"
                    data-l2key="temperature_interieure" data-concat="1" />
                  <span class="input-group-btn">
                    <a class="btn btn-default listCmdInfo roundedRight"><i class="fas fa-list-alt"></i></a>
                  </span>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Température extérieure}}</label>
              <div class="col-sm-4">
                <div class="input-group">
                  <input type="text" class="eqLogicAttr form-control tooltips roundedLeft" data-l1key="configuration"
                    data-l2key="temperature_exterieure" data-concat="1" />
                  <span class="input-group-btn">
                    <a class="btn btn-default listCmdInfo roundedRight"><i class="fas fa-list-alt"></i></a>
                  </span>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Hystérésis min (°C)}}</label>
              <div class="col-sm-2">
                <input type="number" step="0.1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="hysteresis_min" placeholder="1" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Hystérésis max (°C)}}</label>
              <div class="col-sm-2">
                <input type="number" step="0.1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="hysteresis_max" placeholder="1" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Nombre de répétitions}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Nombre de renvois supplémentaires de la commande (1 par minute) pour pallier une erreur de transmission}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="nombre_essais" placeholder="1" />
              </div>
            </div>

            <legend>{{Sécurité et anti-court-cycle}}</legend>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Délai max sonde muette (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Coupe le chauffage par sécurité si la sonde intérieure ne répond plus depuis ce délai (0 = désactivé)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="delai_sonde_muette" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Durée min de chauffe (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Durée minimale avant d'autoriser l'arrêt par hystérésis (0 = désactivé)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="duree_min_chauffe" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Durée min d'arrêt (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Durée minimale avant d'autoriser un redémarrage par hystérésis (0 = désactivé)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="duree_min_arret" placeholder="0" />
              </div>
            </div>

            <legend>{{Anticipation calendrier}}</legend>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Température minimum (°C)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Température extérieure de référence pour le calcul des secondes par degré}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="0.5" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="temp_sec_par_degre" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Secondes par degré}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Pour anticiper la chauffe avant un événement calendrier}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="secondes_par_degre" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Temps mort d'inertie (s)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Latence entre le démarrage et la hausse effective (+0,2 °C), appris automatiquement si l'apprentissage est activé}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="10" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="temps_inertie" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Anticipation maximale (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Durée maximale d'anticipation autorisée avant un événement calendrier (0 = sans limite)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="5" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="anticipation_max" placeholder="180" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Montée min apprentissage (°C)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Hausse minimale de température requise sur un cycle pour valider une mesure d'apprentissage (1.5 °C par défaut)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="0.1" min="0.5" max="10" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="learn_min_diff" placeholder="1.5" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Apprentissage automatique}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Ajuste automatiquement secondes par degré et inertie (régression linéaire, filtre anti-aberrations et rétroaction d'arrivée)}}"></i></sup>
              </label>
              <div class="col-sm-4">
                <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="auto_learn_spd" />
                <a class="btn btn-warning btn-xs" id="bt_resetLearning" style="margin-left:15px;">
                  <i class="fas fa-undo"></i> {{Réinitialiser l'apprentissage}}
                </a>
              </div>
            </div>
          </fieldset>
        </form>

        <form class="form-horizontal">
          <fieldset>
            <div>
              <legend>
                {{Actions démarrage chauffage}}
                <a class="btn btn-primary btn-xs pull-right addAction" data-type="chf_oui"
                  style="position: relative; top : 5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
              </legend>
              <div id="div_chf_oui"></div>
            </div>
          </fieldset>
        </form>

        <form class="form-horizontal">
          <fieldset>
            <div>
              <legend>
                {{Actions arrêt chauffage}}
                <a class="btn btn-primary btn-xs pull-right addAction" data-type="chf_non"
                  style="position: relative; top : 5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
              </legend>
              <div id="div_chf_non"></div>
            </div>
          </fieldset>
        </form>
      </div>

      <!-- Onglet Ouvertures -->
      <div role="tabpanel" class="tab-pane" id="ouverturestab">
        <form class="form-horizontal">
          <fieldset>
            <br /><br />

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Délai avant coupure (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Temps pendant lequel une ouverture doit rester ouverte avant de suspendre la chauffe (0 = immédiat)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="ouverture_delai_arret" placeholder="0" />
              </div>
            </div>

            <div class="form-group">
              <label class="col-sm-2 control-label">{{Délai avant reprise (min)}}
                <sup><i class="fas fa-question-circle tooltips"
                    title="{{Temps après fermeture de toutes les ouvertures avant de reprendre la chauffe (0 = immédiat)}}"></i></sup>
              </label>
              <div class="col-sm-2">
                <input type="number" step="1" min="0" class="eqLogicAttr form-control tooltips" data-l1key="configuration"
                  data-l2key="ouverture_delai_reprise" placeholder="0" />
              </div>
            </div>

            <div>
              <legend>
                {{Capteurs d'ouverture}}
                <a class="btn btn-primary btn-xs pull-right addOpening"
                  style="position: relative; top : 5px;"><i class="fas fa-plus-circle"></i> {{Ajouter un capteur}}</a>
              </legend>
              <div id="div_ouvertures"></div>
            </div>
          </fieldset>
        </form>
      </div>

      <div role="tabpanel" class="tab-pane" id="commandtab">
        <br />
        <table id="table_cmd" class="table table-bordered table-condensed">
          <thead>
            <tr>
              <th>{{Id}}</th>
              <th>{{Nom}}</th>
              <th>{{Type}}</th>
              <th>{{Paramètres}}</th>
              <th>{{Etat}}</th>
              <th>{{Action}}</th>
            </tr>
          </thead>
          <tbody>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Inclusion du fichier javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, nom_du_plugin) -->
<?php include_file('desktop', 'chauffage', 'js', 'chauffage'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
