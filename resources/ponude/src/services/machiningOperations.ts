import { api } from "../api"

export interface MachiningOperation {
  id: string
  naziv: string
  aktivno: boolean
  napomena?: string
  createdAt?: unknown
  updatedAt?: unknown
}

export async function getMachiningOperations(): Promise<MachiningOperation[]> {
  const items = await api.get<MachiningOperation[]>("/machining-operations")
  return items.sort((a, b) => a.naziv.localeCompare(b.naziv))
}

type OperationInput = Pick<MachiningOperation, "naziv" | "aktivno" | "napomena">

export async function addMachiningOperation(input: OperationInput): Promise<string> {
  const operation = await api.post<MachiningOperation>("/machining-operations", input)
  return operation.id
}

export async function updateMachiningOperation(id: string, changes: Partial<OperationInput>): Promise<void> {
  await api.put(`/machining-operations/${encodeURIComponent(id)}`, changes)
}

export async function deleteMachiningOperation(id: string): Promise<void> {
  await api.delete(`/machining-operations/${encodeURIComponent(id)}`)
}
