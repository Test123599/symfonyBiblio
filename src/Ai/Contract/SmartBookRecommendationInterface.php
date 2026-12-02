<?php

namespace App\Ai\Contract;

use App\Ai\Dto\RecommendationRequest;
use App\Ai\Dto\SmartBookRecommendationResult;
use App\Entity\User;

/**
 * Agent 1 : recommandations personnalisées strictement fondées sur le catalogue réel.
 */
interface SmartBookRecommendationInterface
{
    public function recommend(User $student, RecommendationRequest $request): SmartBookRecommendationResult;
}
