# Expiration automatique des réservations

## Principe

Une réservation confirmée est valable **24 heures** à partir de sa création. La
commande `app:reservations:expire` passe au statut `Expirée` toutes les
réservations encore `Confirmée` dont la date d'expiration est atteinte ou
dépassée.

Règles appliquées :

- une réservation `Honorée` n'expire jamais ;
- une réservation `Annulée` n'est jamais modifiée ;
- une réservation déjà `Expirée` reste `Expirée` ;
- le stock du livre n'est jamais modifié par l'expiration ;
- l'opération est idempotente : l'exécuter plusieurs fois ne change rien de plus ;
- une réservation expirée ne peut plus servir à créer un emprunt.

## Exécution manuelle

```powershell
php bin/console app:reservations:expire
```

Exemple de sortie :

```text
 [OK] 3 réservation(s) confirmée(s) expirée(s).
```

La commande est disponible dans les environnements Symfony habituels. Pour un
test sans toucher la base principale :

```powershell
php bin/console app:reservations:expire --env=test
```

## Choix de l'ordonnancement

Le composant `symfony/scheduler` n'est pas installé et son usage exigerait en
plus un worker Messenger tournant en permanence. Pour cet environnement de
développement Windows, l'ordonnancement le plus simple et le plus fiable est le
**Planificateur de tâches Windows**, qui lance directement la commande toutes
les minutes, sans dépendre d'une visite utilisateur.

## Activation sur Windows

Le dépôt fournit deux scripts :

- `scripts/run-reservations-expire.ps1` : exécute la commande et journalise la
  sortie dans `var/log/reservations-expire.log` ;
- `scripts/register-reservation-expiration-task.ps1` : enregistre la tâche
  planifiée avec une exécution toutes les minutes et la règle
  « ne pas démarrer une nouvelle instance si la précédente tourne encore ».

Depuis PowerShell, à la racine du projet :

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\register-reservation-expiration-task.ps1
```

Pour choisir un autre nom de tâche ou intervalle :

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\register-reservation-expiration-task.ps1 `
    -TaskName "Bibliotheque - Expiration reservations" `
    -IntervalMinutes 1
```

Vérifier la tâche :

```powershell
Get-ScheduledTask -TaskName "Bibliotheque - Expiration reservations"
Get-ScheduledTaskInfo -TaskName "Bibliotheque - Expiration reservations"
```

Lancer immédiatement une exécution de contrôle :

```powershell
Start-ScheduledTask -TaskName "Bibliotheque - Expiration reservations"
Get-Content .\var\log\reservations-expire.log -Tail 20
```

Désactiver ou supprimer la tâche :

```powershell
Disable-ScheduledTask -TaskName "Bibliotheque - Expiration reservations"
Unregister-ScheduledTask -TaskName "Bibliotheque - Expiration reservations" -Confirm:$false
```

### Alternative `schtasks`

Si les scripts PowerShell ne sont pas utilisables, l'équivalent en ligne de
commande est :

```powershell
schtasks /Create /SC MINUTE /MO 1 /TN "Bibliotheque - Expiration reservations" `
  /TR "php D:\MasterFinal\Sympfony\WorkSpace\bibliotheque\bin\console app:reservations:expire --no-interaction" `
  /F
```

`schtasks` ne gère pas directement « ne pas lancer une nouvelle instance ». La
commande restant idempotente, deux exécutions simultanées ne produisent pas de
double expiration ; les scripts PowerShell sont toutefois recommandés car ils
ajoutent explicitement `MultipleInstances = IgnoreNew`.

## Sécurité des bases

- Les tests utilisent exclusivement `bb_test`.
- La tâche planifiée utilise l'environnement Symfony par défaut (`dev`), donc la
  base principal `bb`.
- **Ne pas activer la tâche sur `bb` sans accord explicite.** Pour valider le
  fonctionnement sans modifier `bb`, utiliser `--env=test` manuellement.

## Vérifications

```powershell
php bin/phpunit
php bin/console app:reservations:expire --env=test
php bin/console lint:container --env=test
php bin/console lint:twig templates/ --env=test
php bin/console doctrine:schema:validate --env=test
php bin/console debug:router --env=test
```
