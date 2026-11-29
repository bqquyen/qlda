import { NextResponse } from 'next/server';
import type { NextRequest } from 'next/server';

export function middleware(request: NextRequest) {
  const { pathname } = request.nextUrl;

  // Auth routes - redirect to dashboard if already logged in
  if (pathname.startsWith('/login') || pathname.startsWith('/change-password') || pathname.startsWith('/unauthorized')) {
    const hasSession = request.cookies.has('hrm-a-choen-session');
    if (hasSession) {
      return NextResponse.redirect(new URL('/dashboard', request.url));
    }
    return NextResponse.next();
  }

  // Dashboard routes - redirect to login if not logged in
  if (pathname.startsWith('/dashboard') || pathname.startsWith('/employees') || pathname.startsWith('/stores') || pathname.startsWith('/positions') || pathname.startsWith('/shifts') || pathname.startsWith('/schedules') || pathname.startsWith('/attendance') || pathname.startsWith('/leaves') || pathname.startsWith('/exchanges') || pathname.startsWith('/payroll') || pathname.startsWith('/reports') || pathname.startsWith('/profile') || pathname.startsWith('/settings')) {
    const hasSession = request.cookies.has('hrm-a-choen-session');
    if (!hasSession) {
      return NextResponse.redirect(new URL('/login', request.url));
    }
    return NextResponse.next();
  }

  return NextResponse.next();
}

export const config = {
  matcher: ['/((?!api|_next/static|_next/image|favicon.ico).*)'],
};