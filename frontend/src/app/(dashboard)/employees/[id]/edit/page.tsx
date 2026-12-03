import { notFound } from 'next/navigation';
import { EmployeeForm } from '@/components/hrm/employee-form';

export default async function EditPage({ params }: { params: Promise<{ id: string }> }) {
  const id = Number((await params).id);
  if (!Number.isSafeInteger(id) || id < 1) notFound();
  return <EmployeeForm id={id} />;
}
