# DNS Hébergeurs — Guide utilisateur

## Présentation

Le plugin **DNS Hébergeurs** permet de synchroniser automatiquement les enregistrements DNS de vos domaines hébergés chez OVH ou Gandi directement dans GLPI.

---

## Prérequis

- GLPI 11.0.0 ou supérieur
- PHP 8.1+ avec extensions : `curl`, `json`, `openssl`
- Plugin **Additional Fields** (« Champs supplémentaires ») installé et actif
- Plugin **Accounts** (« Comptes ») installé et actif (pour les contacts)

Ces deux plugins sont **obligatoires** : l'installation et l'activation de DNS Hébergeurs sont refusées tant qu'ils ne sont pas actifs. Si l'un d'eux est désactivé ensuite, DNS Hébergeurs est **bloqué** (menu, pages et tâche automatique indisponibles) et un message d'avertissement est affiché aux administrateurs. Réactivez le plugin manquant : DNS Hébergeurs redevient utilisable sans autre action.
- Clés API valides chez vos hébergeurs DNS

---

## Installation

1. Déposez le dossier `dnsmanager/` dans `/var/glpi/plugins/`
2. Dans GLPI : **Configuration → Plugins → DNS Hébergeurs → Installer**
3. Activez le plugin

---

## Configuration initiale

### 1. Paramétrage du plugin

Allez dans **Configuration → Plugins → DNS Hébergeurs → ⚙️**

- **Intitulés entités import** : noms des entités GLPI servant de référence pour le rattachement des domaines lors de l'import (ex: `Sites;Financier`). Les entités parentes de ces entités seront proposées à l'import.

### 2. Droits par profil

Allez dans **Administration → Profils → [votre profil] → onglet DNS Gestion**

| Droit | Description |
|-------|-------------|
| Paramétrage | Modifier la configuration du plugin |
| Comptes | Gérer les comptes DNS hébergeurs |
| Synchronisation | Exécuter les synchronisations |
| Vider le cache | Réinitialiser les mappings |

### 3. Créer un compte DNS hébergeur

Allez dans **Outils → DNS Hébergeurs → + Ajouter**

**Informations générales :**
- **Provider** : OVH/OVHcloud ou Gandi
- **Endpoint / Région** : zone géographique (OVH Europe, OVH Canada, etc.)
- **Fournisseur** : lien vers le fournisseur GLPI correspondant
- **Liste blanche** : domaines à synchroniser (vide = tous)
- **Préavis de facturation (mois)** : délai avant expiration pour la date de renouvellement

**Valeurs par défaut** de l'hébergeur (copiées lors de l'import d'un domaine) :
- Administrateur, Technicien, Financier (via plugin Accounts)
- Propriétaire (utilisateur GLPI)
- Groupe et Groupe responsable

**Authentification OVH** : Application Key (AK), Application Secret (AS), Consumer Key (CK)
→ Créer sur https://eu.api.ovh.com/createApp (ou l'URL régionale correspondant à votre endpoint : `ca` pour Canada, `us` pour USA, etc.)

Droits (Access Rules) à valider lors de la création de la Consumer Key — **lecture seule**, suffisant pour la synchronisation actuelle :

| Méthode | Chemin |
|---------|--------|
| GET | `/me` |
| GET | `/domain` |
| GET | `/domain/*` |
| GET | `/domain/zone/*` |

*Note : `/domain/zone/*` couvre l'ensemble des sous-chemins nécessaires (enregistrements, SOA/TTL par défaut, etc.) — pas besoin de règles séparées par sous-ressource.*

⚠️ Le droit `GET /me` est indispensable — il est utilisé pour valider la connexion (test de connexion) et son omission provoque une erreur `403 This call has not been granted` même si les droits sur `/domain/*` sont corrects.

**Aucun droit d'écriture n'est nécessaire — et il ne faut pas en accorder.** Depuis la version 3.9.7, le plugin ne modifie jamais rien chez le provider : les ajouts, modifications et suppressions faits dans GLPI restent locaux, et aucun réglage de l'interface ne permet de changer cela. La clé doit donc rester en **lecture seule** (règles ci-dessus). Le bouton **"Tester la connexion"** signale si la clé possède des droits d'écriture et recommande de les retirer.

**Authentification Gandi** : Personal Access Token (PAT)
→ Créer sur https://admin.gandi.net → Sécurité → Personal Access Tokens

⚠️ **Un token Gandi est scopé à une seule organisation** (ou au compte personnel) au moment de sa création — il n'existe pas de token "multi-organisations" avec le PAT. Si vous gérez plusieurs organisations Gandi (revendeur, clients multiples...), créez **un compte DNS Hébergeurs par organisation**, chacun avec son propre token dédié à cette organisation précise.

Permissions à cocher lors de la création du token — **lecture seule**, suffisant pour la synchronisation actuelle :
- `Voir les domaines` (`domain:view`)

Aucun droit d'écriture n'est nécessaire ni exploité par le plugin.

*Astuce* : le bouton **"Tester la connexion"** du formulaire de compte Gandi affiche, en cas de succès, l'organisation détectée pour ce token — pratique pour vérifier que le bon token est associé au bon compte.

---

## Synchronisation

### Depuis la fiche d'un compte DNS

- **Rechercher nouveaux domaines** : analyse les domaines, propose l'import des nouveaux
- **Sync rapide** : synchronise directement sans analyse

### Depuis la liste des comptes (Actions massives)

Sélectionnez un ou plusieurs comptes → **Actions → Synchroniser maintenant**

### Depuis la fiche d'un domaine

Dans l'onglet principal → bloc **"Informations de synchronisation DNS"** → bouton **"Synchroniser ce domaine"**

### Automatique (CRON)

**Configuration → Actions automatiques → SyncAllAccounts**

---

## Import de domaines

| Situation | Action |
|-----------|--------|
| Présent provider, absent GLPI | Proposé à l'import avec choix entité |
| En corbeille GLPI, présent provider | Restauré automatiquement + synchronisé |
| Dans GLPI, absent de tous les providers | Proposé pour mise en corbeille |
| Dans GLPI (type Internet), présent provider | Synchronisé automatiquement |

---

## Verrouillage des contacts

Dans le bloc **"Administratif Domaine"**, chaque contact peut être verrouillé individuellement. Un contact verrouillé n'est pas écrasé lors des synchronisations.

---

## Résolution de problèmes

**Erreur 403** : vérifiez la validité de votre clé API (expiration, permissions).

**Domaines non détectés (Gandi)** : seuls les domaines utilisant Gandi LiveDNS sont synchronisés.

**Records en doublon** : videz le cache dans **Configuration → Plugins → DNS Hébergeurs → Vider le cache**.

## Serveur DNS Windows (Active Directory)

Type de fournisseur **Windows DNS (Active Directory)** : remonte, en **lecture seule**, les zones DNS
intégrées à l'AD et leurs enregistrements, par LDAP. L'extension PHP LDAP est requise (GLPI l'exige déjà).

**Compte** : créez un compte du domaine **en lecture seule** (aucun droit d'écriture n'est nécessaire) et
renseignez dans la fiche : le serveur (`ldaps://contrôleur.domaine.local:636` recommandé), le compte
(`utilisateur@domaine.local`), son mot de passe. La base LDAP est détectée automatiquement.
Le bouton **Tester la connexion** affiche les zones trouvées, celles qui seront importées et celles qui sont
ignorées (avec la raison) : c'est le moyen de vérifier la configuration avant toute importation.

**Zones importées** : les zones dont l'extension est une extension Internet (`.com`, `.fr`…) ou une extension
interne déclarée dans la configuration du plugin (*Extensions internes*, par défaut
`local;internal;interne;lan;corp;home;intranet;private`). Sont toujours ignorées : zones inverses (`.arpa`),
zones techniques (`_msdcs…`, `RootDNSServers`, `TrustAnchors`) et zones sans extension.
Seules les zones intégrées à l'AD sont visibles par LDAP.

**Enregistrements importés** : A, AAAA, CNAME, MX, TXT, SRV, NS, PTR. Ne remontent pas : le SOA, les
entrées « glue », les enregistrements **dynamiques** de type A/AAAA/PTR **si l'option correspondante est désactivée** (voir ci-dessous), et, dans
la zone du domaine AD lui-même, les enregistrements techniques (`_msdcs`, `_sites`, `_tcp`, `_udp`).

**Type de domaine** : les domaines GLPI créés ont le type **DNS AD** (nom modifiable dans la configuration du
plugin), distinct du type **Internet** des fournisseurs Internet. Un domaine Internet et un domaine DNS AD de même
nom (DNS externe et DNS interne) sont donc deux domaines GLPI distincts, chacun avec son propre compte et ses
propres enregistrements. Cela suppose qu'aucune règle d'unicité sur le nom des domaines ne soit configurée dans
GLPI (Configuration → Unicité des champs).

**Droits du compte de lecture (serveur DNS Windows)** : un compte du domaine peut s'authentifier et lire la
base de l'annuaire sans pouvoir **lister** le contenu des conteneurs DNS ; Active Directory masque alors les
objets sans renvoyer d'erreur (le test de connexion affiche « 0 zone » et « entrées visibles : 0 »). Il faut
alors déléguer la **lecture seule** sur les conteneurs concernés, depuis un contrôleur de domaine :

```
dsacls "CN=MicrosoftDNS,CN=System,DC=domaine,DC=local" /G "DOMAINE\compte:GR" /I:T
dsacls "CN=MicrosoftDNS,DC=DomainDnsZones,DC=domaine,DC=local" /G "DOMAINE\compte:GR" /I:T
dsacls "CN=MicrosoftDNS,DC=ForestDnsZones,DC=domaine,DC=local" /G "DOMAINE\compte:GR" /I:T
```

(`GR` = lecture générique ; vérifiez la syntaxe avec `dsacls /?` et adaptez les noms.) **N'utilisez pas le groupe
DnsAdmins** : il donne bien plus que la lecture et constitue un chemin connu d'élévation de privilèges.

## Journaux de synchronisation

- **Par compte** : onglet **Journal** de la fiche d'un hébergeur (lecture seule), avec les derniers passages
  (tâche automatique, synchro rapide…), leur état, leur durée et leurs erreurs. L'entrée de menu dédiée a été retirée.
- **Par domaine** : onglet **Journal synchro** de la fiche d'un domaine géré par le plugin, avec les derniers
  passages sur ce domaine (date, origine, état, enregistrements créés / modifiés, erreurs). Le bouton
  « Synchroniser ce domaine » reste dans l'onglet principal du domaine. Le journal du compte (tâche automatique, synchro
  rapide) ne contient pas les synchronisations d'un seul domaine : celles-ci sont tracées dans le journal du domaine.
- **Conservation du journal par hébergeur** : la tâche automatique supprime les lignes du journal d'un hébergeur plus
  anciennes que le nombre de jours réglé dans la configuration du plugin (90 par défaut, de 1 à 3650). La ligne la plus
  récente de chaque hébergeur est toujours conservée.
- **Profondeur** : nombre de passages conservés par domaine, réglable dans la configuration du plugin
  (20 par défaut, de 1 à 1000). Réduire la valeur supprime les plus anciens passages à la prochaine synchronisation ;
  l'augmenter ne reconstitue pas l'historique passé, seulement celui des prochaines synchronisations.

## Fiche d'un hébergeur

La fiche suit la logique habituelle de GLPI, avec des onglets natifs dans la colonne de gauche :

- **Hébergeur** : nom, type de provider, groupe responsable, groupe, état, commentaire (et entité, en
  haut de page), puis les **statistiques** et les trois boutons (**Tester la connexion**, **Rechercher nouveaux
  domaines**, **Sync rapide**).
- **Gestion** : fournisseur GLPI, liste blanche des domaines, préavis de facturation.
- **Valeurs par défaut** : contacts (administrateur, technicien, financier, propriétaire), groupe concerné et empreinte des comptes de contact créés automatiquement.
- **Authentification** : nom de la clé chez le provider, endpoint et identifiants (les champs dépendent du type de
  provider enregistré). Le bouton **Tester la connexion** de cet onglet utilise les valeurs saisies, avant
  enregistrement.
- **Journal** : journal de synchronisation du compte (lecture seule).

**À la création**, seule la fiche de base est saisie. Les onglets Gestion, Valeurs par défaut et Authentification
apparaissent en rouvrant la fiche une fois enregistrée. Chaque onglet a son propre bouton **Enregistrer**, qui ne
modifie que les champs de cet onglet. Si vous changez le type de provider, revoyez l'onglet Authentification.

**Droits sur les domaines** : l'onglet **DNS Gestion** d'un profil rappelle aussi les droits GLPI sur les domaines (ceux de
l'onglet « Gestion » du profil) pour tout régler au même endroit. Ce sont les mêmes droits : les modifier ici ou là
revient au même.

**Enregistrements dynamiques** : les équipements et serveurs qui obtiennent leur adresse par DHCP (ou en statique) et
s'inscrivent eux-mêmes dans le DNS sont des enregistrements « dynamiques ». Le réglage **Importer les enregistrements
dynamiques (serveur DNS Windows)** de la configuration du plugin décide s'ils sont importés (**Oui**, par défaut) ou
ignorés (**Non**, seuls les enregistrements statiques sont importés). Dans la zone d'un domaine Active Directory, ils
peuvent être nombreux. Les enregistrements techniques de l'AD (`_msdcs`, `_sites`, `_tcp`, `_udp`) restent exclus.

## Certificat LDAPS du serveur DNS Windows (installation de l'autorité de certification)

Par défaut, le serveur GLPI ne fait pas confiance à l'autorité de certification interne qui a signé le certificat du
contrôleur de domaine : la connexion LDAPS échoue (« Can't contact LDAP server »). Pour la corriger durablement :

**1. Exporter le certificat de l'autorité (sur Windows).** Console *Certificats* (mmc, certificats de l'ordinateur) →
*Autorités de certification racines de confiance* → *Certificats* → l'autorité (par exemple `BLCONSEILS-CA-SHA256`) →
clic droit → *Toutes les tâches* → *Exporter…* → format **X.509 encodé en base 64 (.CER)**. Enregistrez le fichier
(par exemple `blconseils-ca.cer`).

**2. Copier le fichier sur le serveur GLPI** (FileZilla, dans `/tmp`).

**3. L'installer sur le serveur GLPI** (terminal, trois commandes) :

```
sudo cp /tmp/blconseils-ca.cer /usr/local/share/ca-certificates/blconseils-ca.crt
sudo update-ca-certificates
sudo systemctl reload apache2
```

`update-ca-certificates` doit répondre « 1 added ». Si le fichier n'est pas en base 64 (illisible dans un éditeur de
texte), convertissez-le d'abord : `sudo openssl x509 -inform der -in /tmp/blconseils-ca.cer -out /tmp/blconseils-ca.crt`
puis copiez le `.crt` à l'étape ci-dessus.

**4. Vérifier** (remplacer le nom par celui du contrôleur de domaine) :

```
echo | openssl s_client -connect spirou.blconseils.local:636 2>&1 | grep "Verify return"
```

Le résultat attendu est `Verify return code: 0 (ok)`. Si l'autorité est **intermédiaire**, installez aussi son
autorité racine de la même façon.

**5. Dans GLPI**, fiche de l'hébergeur → onglet **Authentification** : mettez « Vérifier le certificat » à `oui`,
enregistrez, puis **Tester la connexion**.

## Compte de service en lecture seule (serveur DNS Windows)

Ne gardez pas un compte de test en production. Sur un contrôleur de domaine :

1. Créez un utilisateur dédié (par exemple `svc-glpi-dns`), **sans aucun groupe d'administration**, avec un mot de passe
   long qui n'expire pas.
2. Déléguez-lui la lecture des conteneurs DNS (les trois commandes `dsacls` de la section « Droits du compte de lecture »).
3. Dans la fiche de l'hébergeur, onglet **Authentification** : renseignez `svc-glpi-dns@votre-domaine.local` et son mot de
   passe, enregistrez, puis **Tester la connexion** (le test affiche « Connecté en tant que : … »).

## Empreinte des comptes de contact créés automatiquement

Quand l'import ou la synchro crée un compte de contact dans le plugin **Comptes** à partir du registrar, la fiche créée
doit avoir une **empreinte** (la clé de chiffrement du plugin Comptes). Elle se choisit **par hébergeur**, dans l'onglet
**Valeurs par défaut** (« Empreinte (comptes contacts créés) »), dans la liste des empreintes du plugin Comptes ; elle
est appliquée à chaque compte de contact créé ensuite. Les comptes créés **avant** ce réglage ne sont pas modifiés.

## Dépannage

**Un hébergeur répond « 403 » ou une erreur d'authentification.** La clé d'accès chez le fournisseur est probablement
périmée, révoquée ou sans les droits nécessaires. Ouvrez la fiche de l'hébergeur, onglet **Authentification**, et utilisez
**Tester la connexion** : le message indique la cause. Si le compte n'est plus utilisé, passez **Activé** à **Non** sur
sa fiche : la tâche automatique ne l'interroge plus et ne signale plus d'erreur à chaque passage.

**Un onglet du plugin Champs supplémentaires a disparu après une mise à jour** (par exemple l'onglet « Administratif
Domaine » d'un domaine, constaté une fois après la mise à jour de GLPI en 11.0.14 et du plugin Champs supplémentaires en
1.24.8). Ouvrez *Configuration → Champs supplémentaires*, ouvrez le bloc concerné et **enregistrez-le** (même sans
modification) : l'onglet est rétabli. La cause n'est pas établie ; ce n'est pas lié à DNSManage (le bloc et ses droits
étaient intacts). Si cela se reproduit, signalez-le à l'éditeur du plugin Champs supplémentaires.

## Renouvellement des domaines

La **date de renouvellement** d'un domaine (champ « Date de renouvellement » du bloc **Facturation**) est remplie une
seule fois par la synchro (date d'expiration moins le préavis de facturation de l'hébergeur), puis **n'est plus
modifiée** par elle. À chaque renouvellement facturé, on l'avance de quelques années :

- **Un domaine** : dans l'onglet **Facturation** de la fiche, à côté de la date, saisissez le nombre d'années dans
  **Année à ajouter** (1 par défaut) et cliquez sur **Ajout validité**. La date est avancée et enregistrée tout de
  suite ; l'opération est tracée dans l'historique du domaine. **La date d'expiration du domaine est avancée du même
  nombre d'années** (si elle est renseignée). Pour un domaine synchronisé, l'hébergeur fait foi : la synchro remplace
  la date d'expiration par la valeur réelle chez lui, identique une fois le renouvellement fait.
- **Plusieurs domaines** : dans la liste des domaines, cochez-les, ouvrez **Actions**, choisissez **Augmenter la fin
  renouvellement**, saisissez la **durée en années**, puis **Ajout** (ou **Annuler**).

Règles : de 1 à 20 années ; la date doit déjà être renseignée (sinon, le domaine est refusé avec un message) ; il faut
le droit de modification sur le domaine ; le 29 février devient le 28 février d'une année non bissextile.

