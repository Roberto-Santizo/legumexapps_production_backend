<?php

namespace App\Services\Recipients;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\Recipients\RecipientsServiceInterface;
use App\Models\Recipient;
use Illuminate\Http\Request;
use Override;

class RecipientsService implements RecipientsServiceInterface
{
    #[Override]
    public function createRecipient(array $data, mixed $user)
    {
        return Recipient::create([
            'name' => $data['name'],
            'weight' => $data['weight'],
            'created_by' => $user->id,
        ]);
    }

    #[Override]
    public function getRecipients(?string $limit, Request $request)
    {
        $query = Recipient::query()->with('createdBy');

        if ($request->query('name')) {
            $query->where('name', 'LIKE', '%'.$request->query('name').'%');
        }

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getRecipientById(string $id)
    {
        $recipient = Recipient::with('createdBy')->find($id);
        if (! $recipient) {
            throw new NotFoundError('El recipiente no existe');
        }

        return $recipient;
    }

    #[Override]
    public function updateRecipientById(string $id, array $data)
    {
        $recipient = $this->getRecipientById($id);
        $recipient->update($data);

        return true;
    }

    #[Override]
    public function deleteRecipientById(string $id)
    {
        $recipient = $this->getRecipientById($id);

        if ($recipient->productRecords()->exists()) {
            throw new BadRequestError('El recipiente tiene registros de producción y no se puede eliminar');
        }

        $recipient->delete();

        return true;
    }
}
