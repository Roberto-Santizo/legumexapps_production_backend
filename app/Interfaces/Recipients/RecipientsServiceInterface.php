<?php

namespace App\Interfaces\Recipients;

use Illuminate\Http\Request;

interface RecipientsServiceInterface
{
    public function createRecipient(array $data, mixed $user);

    public function getRecipients(?string $limit, Request $request);

    public function getRecipientById(string $id);

    public function updateRecipientById(string $id, array $data);

    public function deleteRecipientById(string $id);
}
