import { useEffect, useState } from 'react'
import { Link, Navigate, Route, Routes } from 'react-router-dom'
import { apiFetch, clearToken, getToken, saveToken } from './api/client'
import { fetchMe } from './api/me'
import LoginPage from './pages/LoginPage'
import RegisterPage from './pages/RegisterPage'
import FeedPage from './pages/FeedPage'
import CreatePostPage from './pages/CreatePostPage'
import PostDetailPage from './pages/PostDetailPage'
import ProfilePage from './pages/ProfilePage'
import MyPostsPage from './pages/MyPostsPage'
import MyApplicationsPage from './pages/MyApplicationsPage'
import NotificationBadge from './components/NotificationBadge'
import NotificationsPage from './pages/NotificationsPage'
import LineCallbackPage from './pages/LineCallbackPage'
import VerifyEmailPage from './pages/VerifyEmailPage'
import ForgotPasswordPage from './pages/ForgotPasswordPage'

export default function App() {
  const [token, setToken] = useState(getToken)
  const [user, setUser] = useState(null)

  // After a reload only the token survives; load the profile so the topbar shows the name.
  useEffect(() => {
    if (!token || user) return
    let active = true
    fetchMe()
      .then((profile) => { if (active) setUser(profile) })
      .catch(() => {})
    return () => { active = false }
  }, [token, user])

  function handleAuth(result) {
    saveToken(result.token)
    setToken(result.token)
    setUser(result.user)
  }

  async function logout() {
    try {
      await apiFetch('/auth/logout', { method: 'POST', auth: true })
    } catch {
      // ponytail: token หมดอายุไปแล้วก็ถือว่าออกแล้ว — ล้างฝั่ง client ต่อ
    }
    clearToken()
    setToken(null)
    setUser(null)
  }

  return (
    <>
      {token && (
        <header className="topbar">
          <Link className="brand" to="/">TEAM FINDER</Link>
          <nav className="topbar-nav">
            <Link to="/">กระดาน</Link>
            <Link to="/me/posts">โพสต์ของฉัน</Link>
            <Link to="/me/applications">ใบสมัครของฉัน</Link>
            <NotificationBadge />
            <Link to="/me">โปรไฟล์</Link>
          </nav>
          <div className="topbar-actions">
            {user && <span className="topbar-user">{user.display_name}</span>}
            <button className="button secondary" type="button" onClick={() => { logout() }}>ออกจากระบบ</button>
          </div>
        </header>
      )}
      {token && user && !user.email_verified && (
        <div className="verify-banner">
          <div className="alert" role="status">
            ยืนยันอีเมลก่อนโพสต์หาทีมหรือสมัครเข้าทีม — <Link to="/verify-email">กรอกรหัสยืนยัน</Link>
          </div>
        </div>
      )}
      <Routes>
        <Route path="/" element={token ? <FeedPage /> : <Navigate to="/login" replace />} />
        <Route path="/posts/new" element={token ? <CreatePostPage /> : <Navigate to="/login" replace />} />
        <Route path="/posts/:id/edit" element={token ? <CreatePostPage /> : <Navigate to="/login" replace />} />
        <Route path="/posts/:id" element={token ? <PostDetailPage /> : <Navigate to="/login" replace />} />
        <Route path="/me" element={token ? <ProfilePage /> : <Navigate to="/login" replace />} />
        <Route path="/me/posts" element={token ? <MyPostsPage /> : <Navigate to="/login" replace />} />
        <Route path="/me/applications" element={token ? <MyApplicationsPage /> : <Navigate to="/login" replace />} />
        <Route path="/me/notifications" element={token ? <NotificationsPage /> : <Navigate to="/login" replace />} />
        <Route path="/verify-email" element={token ? <VerifyEmailPage user={user} onVerified={setUser} /> : <Navigate to="/login" replace />} />
        <Route path="/line/callback" element={token ? <LineCallbackPage /> : <Navigate to="/login" replace />} />
        <Route path="/login" element={token ? <Navigate to="/" replace /> : <LoginPage onAuth={handleAuth} />} />
        <Route path="/forgot-password" element={token ? <Navigate to="/" replace /> : <ForgotPasswordPage />} />
        <Route path="/register" element={token ? <Navigate to="/" replace /> : <RegisterPage onAuth={handleAuth} />} />
        <Route path="*" element={<Navigate to={token ? '/' : '/login'} replace />} />
      </Routes>
    </>
  )
}
