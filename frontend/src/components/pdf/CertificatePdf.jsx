import { formatDate } from '../../utils'

// The training certificate as a wide A4 page.
// The number and the link at the bottom let anyone check it on TaskBridge.
const CertificatePdf = ({ certificate }) => {
  const c = certificate
  return (
    <div className='cert-sheet'>
      <div className='cert-frame'>
        <div className='cert-top'>
          <p className='cert-brand'>
            Task<span>Bridge</span>
          </p>
          <p className='cert-number'>Certificate No. {c.code}</p>
        </div>

        <p className='cert-kicker'>Certificate of completion</p>
        <p className='cert-small'>This is to certify that</p>
        <h1 className='cert-name'>{c.student.name}</h1>
        {c.student.university && (
          <p className='cert-small'>
            {c.student.major ? c.student.major + ' · ' : ''}
            {c.student.university}
          </p>
        )}

        <p className='cert-text'>has successfully completed the training</p>
        <h2 className='cert-training'>{c.training.title}</h2>
        <p className='cert-text'>
          at <strong>{c.company.name}</strong>
        </p>

        <div className='cert-facts'>
          <div>
            <span>Duration</span>
            <strong>{c.training.duration_weeks} weeks</strong>
          </div>
          <div>
            <span>Type</span>
            <strong>
              {c.training.mode}
              {c.training.location ? ' · ' + c.training.location : ''}
            </strong>
          </div>
          <div>
            <span>Started</span>
            <strong>{formatDate(c.training.start_date)}</strong>
          </div>
          <div>
            <span>Completed</span>
            <strong>{formatDate(c.completed_at)}</strong>
          </div>
        </div>

        {c.training.skills.length > 0 && <p className='cert-skills'>Skills: {c.training.skills.join(' · ')}</p>}

        <div className='cert-bottom'>
          <div className='cert-sign'>
            <strong>{c.company.name}</strong>
            <span>Training provider</span>
          </div>
          <div className='cert-verify'>
            <span>Check this certificate at</span>
            <strong>{c.verify_url}</strong>
          </div>
          <div className='cert-sign right'>
            <strong>TaskBridge</strong>
            <span>Issued {formatDate(c.issued_at)}</span>
          </div>
        </div>
      </div>
    </div>
  )
}

export default CertificatePdf
