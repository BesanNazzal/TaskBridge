import axios from 'axios'
import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Award, BadgeCheck, Search, XCircle } from 'lucide-react'
import { API_URL } from '../../config'
import { formatDate, getErrorMessage } from '../../utils'

// Public page: a university or an employer checks a training certificate by its number.
// /verify            -> type the number
// /verify/TB-XXXX-XXXX -> the result
const VerifyCertificate = () => {
  const { code } = useParams()
  const navigate = useNavigate()
  const [number, setNumber] = useState(code || '')
  const [certificate, setCertificate] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  const check = async (value) => {
    setLoading(true)
    setError('')
    setCertificate(null)
    try {
      const result = await axios.get(API_URL + '/certificates/' + encodeURIComponent(value))
      setCertificate(result.data.data)
    } catch (err) {
      setError(getErrorMessage(err))
    }
    setLoading(false)
  }

  useEffect(() => {
    if (code) {
      setNumber(code)
      check(code)
    }
  }, [code])

  const submit = (e) => {
    e.preventDefault()
    const value = number.trim().toUpperCase()
    if (value) navigate('/verify/' + value)
  }

  const c = certificate

  return (
    <div className='container-narrow verify-page'>
      <section className='card verify-search'>
        <span className='verify-icon'>
          <Award size={26} />
        </span>
        <h1>Check a training certificate</h1>
        <p className='muted'>Enter the number printed on the certificate, for example TB-7KQ2-M9XA.</p>
        <form className='verify-form' onSubmit={submit}>
          <input
            className='input'
            value={number}
            placeholder='TB-XXXX-XXXX'
            maxLength={20}
            onChange={(e) => setNumber(e.target.value)}
          />
          <button className='btn btn-primary' type='submit' disabled={loading}>
            <Search size={16} /> {loading ? 'Checking...' : 'Check'}
          </button>
        </form>
      </section>

      {error && (
        <section className='card verify-result invalid'>
          <XCircle size={28} />
          <div>
            <h2>Certificate not found</h2>
            <p>{error}</p>
          </div>
        </section>
      )}

      {c && (
        <section className='card verify-result valid'>
          <div className='verify-status'>
            <BadgeCheck size={30} />
            <div>
              <h2>Valid certificate</h2>
              <p>
                Issued by TaskBridge on {formatDate(c.issued_at)} · No. <strong>{c.code}</strong>
              </p>
            </div>
          </div>

          <div className='verify-grid'>
            <div>
              <span>Student</span>
              <strong>{c.student.name}</strong>
              {c.student.university && (
                <small>
                  {c.student.major ? c.student.major + ' · ' : ''}
                  {c.student.university}
                </small>
              )}
            </div>
            <div>
              <span>Training</span>
              <strong>{c.training.title}</strong>
              <small>
                {c.training.mode}
                {c.training.location ? ' · ' + c.training.location : ''}
              </small>
            </div>
            <div>
              <span>Company</span>
              <strong>{c.company.name}</strong>
              {c.company.website && (
                <small>
                  <a href={c.company.website} target='_blank' rel='noreferrer'>
                    {c.company.website.replace(/^https?:\/\//, '')}
                  </a>
                </small>
              )}
            </div>
            <div>
              <span>Duration</span>
              <strong>{c.training.duration_weeks} weeks</strong>
              <small>
                {formatDate(c.training.start_date)} to {formatDate(c.completed_at)}
              </small>
            </div>
          </div>

          {c.training.skills.length > 0 && (
            <div className='chip-list'>
              {c.training.skills.map((skill) => (
                <span key={skill} className='chip'>
                  {skill}
                </span>
              ))}
            </div>
          )}
          {c.company_note && (
            <div className='company-reply'>
              <strong>Company note:</strong> {c.company_note}
            </div>
          )}
        </section>
      )}
    </div>
  )
}

export default VerifyCertificate
