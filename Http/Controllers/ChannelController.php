<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\PinForumChannelAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\ToggleForumChannelEnabledAction;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumChannelData;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\SaveChannelRequest;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Queries\GetForumChannelsQuery;

final class ChannelController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
    ) {}

    public function index(Request $request, GetForumChannelsQuery $query, ForumAuthorizer $authorizer): JsonResponse
    {
        $channels = $query($this->shouldIncludeDisabled($request, $authorizer));

        return new JsonResponse(['data' => $channels->values()->all()]);
    }

    public function store(SaveChannelRequest $request, SaveForumChannelAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $input = ForumChannelInput::fromValidated($request->validated());
            $channel = $action($input, $this->actors->requireId());

            return new JsonResponse(['data' => ForumChannelData::fromModel($channel)], 201);
        });
    }

    public function update(
        SaveChannelRequest $request,
        ForumChannel $channel,
        SaveForumChannelAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $channel, $action): JsonResponse {
            $input = ForumChannelInput::fromValidated($request->validated());
            $updated = $action($input, $this->actors->requireId(), $channel);

            return new JsonResponse(['data' => ForumChannelData::fromModel($updated)]);
        });
    }

    public function destroy(ForumChannel $channel, DeleteForumChannelAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($channel, $action): JsonResponse {
            $action($channel, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }

    public function pin(Request $request, ForumChannel $channel, PinForumChannelAction $action): JsonResponse
    {
        $validated = $request->validate(['pinned' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $channel, $action): JsonResponse {
            $updated = $action($channel, $this->actors->requireId(), (bool) $validated['pinned']);

            return new JsonResponse(['data' => ForumChannelData::fromModel($updated)]);
        });
    }

    public function enabled(
        Request $request,
        ForumChannel $channel,
        ToggleForumChannelEnabledAction $action,
    ): JsonResponse {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $channel, $action): JsonResponse {
            $updated = $action($channel, $this->actors->requireId(), (bool) $validated['enabled']);

            return new JsonResponse(['data' => ForumChannelData::fromModel($updated)]);
        });
    }

    private function shouldIncludeDisabled(Request $request, ForumAuthorizer $authorizer): bool
    {
        return $request->boolean('include_disabled') && $this->canIncludeDisabled($authorizer);
    }

    private function canIncludeDisabled(ForumAuthorizer $authorizer): bool
    {
        $actorId = $this->actors->optionalId();

        if ($actorId === null) {
            return false;
        }

        return $this->allowsChannelAdminAbility($actorId, $authorizer);
    }

    private function allowsChannelAdminAbility(string $actorId, ForumAuthorizer $authorizer): bool
    {
        return $authorizer->allows(new ForumAuthorizationContext($actorId, ForumAbility::ChannelEnable))
            || $authorizer->allows(new ForumAuthorizationContext($actorId, ForumAbility::ChannelUpdate));
    }
}
