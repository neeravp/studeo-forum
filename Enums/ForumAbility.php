<?php

declare(strict_types=1);

namespace Studeo\Forum\Enums;

enum ForumAbility: string
{
    case ChannelCreate = 'forum.channel.create';
    case ChannelUpdate = 'forum.channel.update';
    case ChannelDelete = 'forum.channel.delete';
    case ChannelPin = 'forum.channel.pin';
    case ChannelEnable = 'forum.channel.enable';
    case TagCreate = 'forum.tag.create';
    case TagUpdate = 'forum.tag.update';
    case TagDelete = 'forum.tag.delete';
    case ThreadCreate = 'forum.thread.create';
    case ThreadUpdate = 'forum.thread.update';
    case ThreadDelete = 'forum.thread.delete';
    case ThreadPin = 'forum.thread.pin';
    case ThreadLock = 'forum.thread.lock';
    case ThreadEnable = 'forum.thread.enable';
    case PostCreate = 'forum.post.create';
    case PostUpdate = 'forum.post.update';
    case PostDelete = 'forum.post.delete';
    case PostReact = 'forum.post.react';
    case PostFlag = 'forum.post.flag';
    case PostModerate = 'forum.post.moderate';
    case AnswerCreate = 'forum.answer.create';
    case AnswerUpdate = 'forum.answer.update';
    case AnswerDelete = 'forum.answer.delete';
    case AnswerReact = 'forum.answer.react';
    case AnswerFlag = 'forum.answer.flag';
    case AnswerModerate = 'forum.answer.moderate';
    case CommentCreate = 'forum.comment.create';
    case CommentUpdate = 'forum.comment.update';
    case CommentDelete = 'forum.comment.delete';
    case CommentReact = 'forum.comment.react';
    case CommentFlag = 'forum.comment.flag';
    case CommentModerate = 'forum.comment.moderate';
    case UserSuspend = 'forum.user.suspend';
}
