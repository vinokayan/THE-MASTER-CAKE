<?php

namespace App\Http\Controllers\Api;

use App\Domain\Customer\Models\CustomerAddress;
use App\Domain\Customer\Services\CustomerAddressService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerAddressRequest;
use App\Http\Requests\Customer\UpdateCustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerAddressController extends Controller
{
    public function index(Request $request, CustomerAddressService $addresses): AnonymousResourceCollection
    {
        return CustomerAddressResource::collection($addresses->listForUser($request->user()));
    }

    public function store(StoreCustomerAddressRequest $request, CustomerAddressService $addresses): JsonResponse
    {
        return (new CustomerAddressResource($addresses->createForUser($request->user(), $request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(
        Request $request,
        CustomerAddress $address,
        CustomerAddressService $addresses,
    ): CustomerAddressResource {
        return new CustomerAddressResource($addresses->findForUser($request->user(), $address));
    }

    public function update(
        UpdateCustomerAddressRequest $request,
        CustomerAddress $address,
        CustomerAddressService $addresses,
    ): CustomerAddressResource {
        return new CustomerAddressResource(
            $addresses->updateForUser($request->user(), $address, $request->validated()),
        );
    }

    public function destroy(
        Request $request,
        CustomerAddress $address,
        CustomerAddressService $addresses,
    ): Response {
        $addresses->deleteForUser($request->user(), $address);

        return response()->noContent();
    }

    public function setDefault(
        Request $request,
        CustomerAddress $address,
        CustomerAddressService $addresses,
    ): CustomerAddressResource {
        return new CustomerAddressResource($addresses->setDefaultForUser($request->user(), $address));
    }
}
