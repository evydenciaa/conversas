import sys, unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
import pipeline as p
class TestEvidence(unittest.TestCase):
    def test_ack_not_proposal(self):
        b={'facts':{'items':[],'dispatches':[],'clicks':[]},'messages':[{'button':'btnNatal'}]}
        self.assertEqual(p.technical(b),'Clique sem envio localizado')
    def test_unknown(self):
        b={'facts':{'items':[{'outbox_status':'submitting'}],'dispatches':[],'clicks':[]},'messages':[]}
        self.assertEqual(p.technical(b),'Envio inconclusivo')
    def test_accept_not_delivery(self):
        b={'facts':{'items':[{'accepted_at':'x','provider_message_id':'y'}],'dispatches':[],'clicks':[]},'messages':[]}
        self.assertEqual(p.technical(b),'Aceite do provedor')
    def test_formula(self): self.assertEqual(p.safe('=1'),"'=1")
    def test_stale(self):
        with self.assertRaises(ValueError):p.validate({'id':'a','fingerprint':'new'},{'id':'a','fingerprint':'old'})
if __name__=='__main__':unittest.main()
