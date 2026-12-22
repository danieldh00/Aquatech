<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Domains\Team\RoleTemplates;
use Illuminate\Http\JsonResponse;

/**
 * The catalogue of rights with its domains and the templates, for the role editor.
 */
final class ListRightsController
{
    public function __invoke(): JsonResponse
    {
        $rights = [];
        foreach (Rights::all() as $key => $info) {
            $rights[] = [
                'key' => $key,
                'label' => $info['label'],
                'description' => $info['description'],
                'kinds' => $info['kinds'],
                'locked' => $info['locked'],
                'needs' => $info['needs'],
                'type' => $info['type'],
                'domain' => $info['domain'],
            ];
        }

        $domains = [];
        foreach (Rights::DOMAINS as $key => $info) {
            $domains[] = ['key' => $key, 'group' => $info['group'], 'label' => $info['label'], 'description' => $info['description']];
        }

        return new JsonResponse(['data' => $rights, 'kinds' => Rights::KINDS, 'groups' => Rights::GROUPS, 'levels' => Rights::LEVELS, 'domains' => $domains, 'templates' => RoleTemplates::all()]);
    }
}
