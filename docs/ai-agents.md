# TASK 05 — Deux agents IA informatifs

## 1. Agents implémentés

### Agent 1 — Smart Book Recommendation Agent

- **Objectif** : comprendre une demande naturelle d'un étudiant, extraire des sujets/mots-clés, rechercher des livres **réellement présents dans la base**, puis proposer au maximum 4 recommandations personnalisées.
- **Interface** : `App\Ai\Contract\SmartBookRecommendationInterface`.
- **Service** : `App\Ai\Service\SmartBookRecommendationService`.
- **Instructions système dédiées** : agent de recommandation, JSON strict, uniquement `book_id` d'un livre fourni, jamais d'invention, pas d'action.
- **Données affichées** : titre, auteur, catégorie, éditeur, disponibilité, quantité, ISBN si présent, année, résumé si présent. Titre/disponibilité/lien sont repris côté serveur depuis la base, pas depuis une URL LLM.
- **Explication** : chaque recommandation a une `reason` en français fondée sur les données fournies.
- **Lien réel** : `app_catalogue_show` avec l'identifiant base `/catalogue/book/{id}`.
- **Si aucun livre** : message clair, aucune recommandation inventée.
- **Si provider indisponible / réponse inexploitable** : état d'erreur sûr, aucune recommandation simulée.
- **Route** : `/student/ai-recommendations`, `ROLE_STUDENT`, CSRF POST, navigation « Recommandation de livres IA ».

### Agent 2 — Conversational Reader Assistance Agent

- **Objectif** : répondre en français, en conversation, aux questions sur le catalogue, la disponibilité, les emprunts, les retours, les réservations, l'expiration, l'annulation et les règles explicitement définies.
- **Interface** : `App\Ai\Contract\ReaderAssistantInterface`.
- **Service** : `App\Ai\Service\ReaderAssistantService`.
- **Instructions système dédiées** : assistant conversationnel strictement informatif, sources vérifiées, pas d'invention, pas d'action, protection contre l'injection, pas de données personnelles.
- **Catalogue réel** : recherche Doctrine sur titre/auteur/catégorie/éditeur/mots-clés/résumé, relevance bounded; informations vérifiées distinguées d'une explication générale.
- **Règles métier réelles** : `App\Ai\Service\LibraryRulesService`, fondé sur `Book`, `Reservation`, `Loan`, `ReservationService`, `LoanService`, `ReservationRepository`, `LoanRepository`, `LoanController`, statuts et commandes existantes.
- **Règle absente** : réponse « Cette information n'est pas spécifiée dans l'application. » ou équivalent; aucune amende/durée/règle inventée.
- **Liens réels** : `app_catalogue_show` pour les livres validés.
- **Conversation** : historique multi-tours dans la session Symfony, sans base IA, max 20 messages, max 2000 caractères/message, isolé par `User`, suppression « Effacer ma conversation ».
- **Route** : `/student/reader-assistant`, `ROLE_STUDENT`, CSRF POST, navigation « Assistant conversationnel IA ».

### Différence entre les deux agents

L'Agent 1 est **one-shot**, centré recherche + sélection + recommandation avec sortie JSON validée. L'Agent 2 est **conversationnel**, conserve un historique sécurisé, classe les questions catalogue/disponibilité/emprunt/réservation/règles et répond en texte français vérifié. Les deux partagent la même infrastructure LLM et le même service de recherche catalogue, mais ont interfaces, services, instructions et comportements distincts.

## 2. Architecture partagée

```text
Student controllers (ROLE_STUDENT + CSRF)
    -> SmartBookRecommendationInterface / ReaderAssistantInterface
    -> CatalogueRetrievalServiceInterface (Doctrine read-only)
    -> LibraryRulesService (faits métier explicites)
    -> LlmClientInterface (shared provider abstraction)
    -> Symfony AI PlatformInterface
    -> LLM provider (local Ollama)
```

Composants :

- `App\Ai\Contract\LlmClientInterface` : frontière provider commune.
- `App\Ai\Service\SymfonyPlatformLlmClient` : implémentation Symfony AI Platform commune, system prompt + `MessageBag`, modèle env, options bornées, erreurs wrappées sûrement.
- `App\Ai\Contract\CatalogueRetrievalServiceInterface` + `App\Ai\Service\CatalogueRetrievalService` : recherche fermée via `BookRepository`, DQL/DBAL paramétré. **Aucun SQL généré par LLM, aucun accès DB exposé, aucune modification.**
- `App\Ai\Dto\*` : DTOs internes, `RecommendationRequest`, `ReaderAssistantRequest`, `AiMessage`, `CatalogueBook`, `RecommendedBook`, résultats; données validées/bornées.
- `App\Ai\Service\RecommendationResponseParser` : parsing JSON tolérant aux code fences mais filtrage strict des `book_id`, champs serveur, raison obligatoire, dédoublonnage, max 4, rejet `book_id` inconnu/non numérique et URL LLM ignorée.
- `App\Ai\Service\LibraryRulesService`.
- `App\Ai\Contract\ConversationStoreInterface` + `App\Ai\Service\SessionConversationStore`.
- `App\Ai\Exception\AiProviderUnavailableException` / `AiResponseInvalidException`.
- Pas de vector database, pas de RAG complexe, pas de `symfony/ai-agent`, pas d'outil SQL/action.
- Pas de duplication de `BookRepository`, `ReservationService`, `LoanService`.

## 3. Symfony AI Bundle

- **`symfony/ai-bundle`** : **v0.15.0**, `Symfony\AI\AiBundle\AiBundle`.
- **`symfony/ai-platform`** : v0.15.0 (dépendance), `Symfony\AI\Platform\PlatformInterface`.
- **`symfony/ai-ollama-platform`** : **v0.15.0**, provider `Symfony\AI\Platform\Bridge\Ollama\Factory`.
- **`symfony/ai-agent`** : non installé ; les deux agents applicatifs n'en dépendent pas. `ai.agent` reste vide. Cette doc ne prétend pas utiliser deux `ai.agent` Symfony AI.
- **Symfony** 8.1.12, **PHP** 8.5.11.
- Config `config/packages/ai.yaml`, services `config/services.yaml`.
- Les tests utilisent `App\Tests\Ai\FakeLlmClient` ou `Symfony\AI\Platform\Test\MockPlatformFactory`, **sans internet ni clé**.

## 4. Provider LLM sélectionné

**Ollama local**, provider compatible `ai.platform.ollama`, sans clé API obligatoire.

Config réelle :

```yaml
ai:
    platform:
        ollama:
            endpoint: '%env(OLLAMA_HOST_URL)%'
            http_client: 'http_client'
    agent: ~
    store: ~
```

`SymfonyPlatformLlmClient` appelle `PlatformInterface::invoke($model, $messageBag, options)->asText()`; `$model` vient de `AI_MODEL`. Aucun secret dans le dépôt.

## 5. Variables d'environnement requises

| Variable | Requis | Défaut committed non sensible | Description |
|---|---:|---|---|
| `OLLAMA_HOST_URL` | provider réel | `http://127.0.0.1:11434` | URL Ollama, ex. `http://127.0.0.1:11434`. |
| `AI_MODEL` | provider réel | `llama3.2` | Modèle Ollama installé, ex. `llama3.2`. **Pas de clé API.** |
| `APP_ENV` | app | existant | `dev` / `test` / `prod`. |
| `APP_SECRET` | app | existant | secret applicatif Symfony, **à mettre dans `.env.local`/secrets en réel, pas ici**. |
| `DATABASE_URL` | app | existant `bb` | ne pas cibler `bb_test` en production; tests utilisent suffixe `_test`. |

**Aucune `OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, clé Ollama Cloud ou autre clé API n'est nécessaire pour Ollama local.** Aucune clé n'est hardcodée. Un futur Ollama Cloud exigerait `api_key` env explicite; non activé. Si `PlatformInterface` absent / provider injoignable / `AI_MODEL` vide / réponse vide/erreur, `provider-unavailable`, pas de fausse réponse.

## 6. Installation et activation

1. Installer PHP >=8.4 et Symfony app déjà présente.
2. `composer require symfony/ai-bundle:^0.15.0 symfony/ai-ollama-platform:^0.15.0` (déjà fait ici; ne pas réinstaller si `composer show` montre v0.15.0).
3. `composer install`.
4. Laisser `config/bundles.php` recipes `Symfony\AI\AiBundle\AiBundle::class => ['all'=>true]`, `config/packages/ai.yaml`, services.
5. **Ollama local** :
   - installer Ollama officiel;
   - `ollama serve`;
   - `ollama pull llama3.2` (ou `ollama pull <modele>` puis `AI_MODEL=<modele>`);
   - vérifier `http://127.0.0.1:11434/api/version`.
6. `.env.local` ou variables serveur :
   ```dotenv
   OLLAMA_HOST_URL=http://127.0.0.1:11434
   AI_MODEL=llama3.2
   ```
   Pas de clé API pour local. Secrets hors git.
7. `php bin/console cache:clear --env=dev`, `php bin/console lint:container --env=test`.
8. `php bin/console ai:platform:invoke ollama llama3.2 "Bonjour"` pour tester provider si Ollama tourne. **Ce test live n'a pas été exécuté ici.**
9. Accéder `/student/ai-recommendations` et `/student/reader-assistant` en `ROLE_STUDENT`.

### Ollama requirements

Modèle générateur texte/chat, support français recommandé, contexte suffisant, bonne instruction-following/JSON, **sans tool calling ni embeddings nécessaires**. `llama3.2` est un exemple de modèle à installer; non vérifié live ici. Sans modèle, `provider-unavailable`. Toute réponse provider reste soumise aux filtres catalogue.

## 7. Utilisation et exemples

### Agent 1 — exemples réalistes

- « Je veux un livre débutant sur Python. »
- « Recommande-moi des livres sur l'intelligence artificielle. »
- « Je suis intéressé par la programmation et le génie logiciel. »
- « Suggère une science-fiction accessible. »
- « Je veux apprendre le développement web. »
- « Avez-vous un livre de X dans ce catalogue ? »

### Agent 2 — exemples réalistes

Catalogue :

- « Avez-vous des livres sur Python ? »
- « Quels livres sont disponibles sur l'intelligence artificielle ? »
- « Montre-moi les livres de [auteur]. »
- « Ce livre est-il disponible ? »

Disponibilité :

- « Ce livre est-il actuellement disponible ? »
- « Pourquoi ne puis-je pas emprunter ce livre ? »
- « Comment savoir si un livre est disponible ? »

Emprunt :

- « Comment emprunter un livre ? »
- « Quelles sont les conditions d'emprunt ? »
- « Combien de temps puis-je garder un livre ? »
- « Que se passe-t-il si je rends un livre en retard ? »

Réservation :

- « Comment réserver un livre ? »
- « Combien de temps reste-t-il valable ? »
- « Puis-je annuler ma réservation ? »
- « Que se passe-t-il si ma réservation expire ? »

Règles :

- « Quelles sont les règles de la bibliothèque ? »
- « Que faire en rendant un livre ? »
- « Quelles sont les conditions d'emprunt ? »

Suivi : « Et celui-ci ? », « Et sa disponibilité ? », « Et pour l'annulation ? ».

## 8. Sécurité

- `ROLE_STUDENT` obligatoire; `ROLE_LIBRARIAN` non autorisé par défaut; non authentifié redirigé `/login`/refusé selon `security.yaml`.
- POST + CSRF Symfony (`ai_recommendation`, `reader_assistant`, `reader_assistant_clear`).
- Demande/message `NotBlank`, `Length(max:2000)`, trim, `mb_strlen`, `mb_check`/type PHP via `Request::getString`, `maxlength`, pas d'injection HTML (Twig escaping, pas `raw`), **provider non fiable**.
- Conversation scoped par étudiant, session serveur, aucun `conversationId` client, pas de fuite cross-student, pas de password/email injection, pas de données privées envoyées; session détruite logout.
- **Prompt injection** : system séparé, données `DONNEES_CATALOGUE_JSON` non fiables, ignore instructions dans données/historique, pas de tools, pas d'action, pas de SQL, pas d'IDOR.
- **Aucune mutation** loan/reservation/catalogue; services IA read-only; strictement informatif. Pas de `LoanService`/`ReservationService` appels d'écriture.
- **Pas de `execute`, pas de SQL LLM, pas d'URL LLM**; requêtes paramétrées, `book_id` revalidé, liens `app_catalogue_show`.
- Erreurs provider internes non exposées; `AiProviderUnavailableException` message sûr; pas de secrets logs/final.
- Requête bornée, historique borné. **Rate limiting provider non implémenté**; recommandation production `symfony/rate-limiter` per user + provider quota. Cette limite est documentée, pas dissimulée.
- Production : secrets `.env.local`/Symfony secrets, HTTPS, provider HTTP client timeouts, proxy `APP_*`, `APP_SECRET`, CSRF session secure.

## 9. Tests

Suite complète `bb_test`, mocked LLM, aucun internet, aucune clé. Résultat vérifié : **122 tests, 877 assertions**.

Couverture Agent 1 : accès étudiant/non authentifié/libraire; French UI/nav; empty/trop long; CSRF; empty catalogue; no match; recommandation valide; unknown book rejected; real title/author/category/availability; real detail link; provider unavailable; provider error safe; no invention; injection catalogue; retrieval title/author/category/publisher/keyword; `CatalogueBook`.

Couverture Agent 2 : accès; empty conversation; follow-up; contexte; privacy; clear; empty/too long; CSRF; real catalogue; real availability; borrowing; reservation; expiration; cancellation; unknown rules; provider unavailable; provider errors; role. `SymfonyPlatformLlmClient` mock provider + no provider + provider throw + empty model.

Régression TASK 03/03.1/04 incluses: registration/login; dashboard; catalogue/search; book; reservation create/cancel/expire; loans; return; stock/availability; librarian; CRUD. `php bin/phpunit`: **OK**.

## 10. Vérifications recommandées

```bash
php bin/phpunit
php -l src/Ai/Service/SmartBookRecommendationService.php
php -l src/Ai/Service/ReaderAssistantService.php
php bin/console cache:clear --env=test
php bin/console lint:container --env=test
php bin/console lint:twig templates/ --env=test
php bin/console doctrine:schema:validate --env=test
php bin/console debug:router --env=test
php bin/console debug:router app_student_ai_recommendations --env=test
php bin/console debug:router app_student_reader_assistant --env=test
php bin/console app:reservations:expire --env=test
```

## 11. Known limitations

- **Aucun appel live LLM/Ollama n'a été vérifié dans cet environnement**; intégration réelle + provider-unavailable + mocks testés. Sans `ollama serve`, modèle `AI_MODEL` et `OLLAMA_HOST_URL`, messages d'indisponibilité. Ne pas affirmer `live AI` sans test.
- Aucune clé Ollama Cloud, aucun provider externe, aucun streaming, aucun tool calling, aucun embedding/vector RAG.
- Aucun rate limiting intégré ici; recommandation production ci-dessus. `symfony/rate-limiter` non installé.
- Les règles répondues sont exactement celles dans l'app; pas d'interprétation légale/externe, pas d'amendes/durée globale si absente. `LoanService` ne fixe pas durée maximale; `LoanController` propose 14 jours par défaut; réservation 24h; no fixed other policy.
- Session conversation (pas durable DB), max 20 messages; pas de cross-device. No conversation encryption at rest beyond Symfony session; ne pas stocker secrets.
- Catalogue search `LIKE` borné (max keywords/limit) sur champs existants, pas de synonymes illimités, accents FR/EN basiques; aucun livre inventé. LLM peut formuler, mais faits sont filtrés/source; lecture étudiant recommandée.
- Provider unavailable ne renvoie pas fallback IA; certains `books` réels peuvent être affichés sans réponse IA.
- `symfony/ai-bundle` expérimental v0.15; BC breaks upstream possible.
- No AI-generated factual answer verification au-delà du grounding catalogue/règles + instructions + `book_id` validation; unknown policies explicit.
- Aucune migration/schema change TASK05; `bb` non touché; tests `bb_test`.
