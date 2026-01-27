<?php
// Trace professor assignment logic

// At 08:00: 10 profs needed, all have 0 count, so first 10 alphabetically get picked
// After 08:00: Those 10 have count=1

// At 09:40: 7 profs needed. Sort should prefer those with count=1
// BUT... wait, we have Amphi 6, 7, 8 and salle 5.305
// Let's see who was at those amphis at 08:00

echo "At 08:00:\n";
echo "- Amphi 4: Kamel BOUHADJAR, Nassim CHABANE\n";
echo "- Amphi 5: Adel BOUDJEMA, Tarek BENYAHIA\n";
echo "- Amphi 6: Farid BENDOUHOU, Tahar BENBRAHIM\n";
echo "- Amphi 7: Djamel BELKACEM, Mohammed BENALI\n";
echo "- Amphi 8: Fares ABDELLAH, Yacine ABDELKADER\n";
echo "\n";

echo "At 09:40:\n";
echo "- Amphi 6: Farid BENDOUHOU, Tahar BENBRAHIM (SAME!)\n";
echo "- Amphi 7: Djamel BELKACEM, Mohammed BENALI (SAME!)\n";
echo "- Amphi 8: Fares ABDELLAH, Yacine ABDELKADER (SAME!)\n";
echo "- 5.305: Tarek BENYAHIA (WAS at Amphi 5 at 08:00)\n";
echo "\n";
echo "GOOD! Same professors reused!\n\n";

echo "At 11:20:\n";
echo "- Amphi 6: Reda DAHMAN, Tahar DAOUI (NEW!)\n";
echo "- Amphi 7: Abdelkader CHERKAOUI, Fodil CHIKHI (NEW!)\n";
echo "- Amphi 8: Chahine CHERIFI, Chakib CHERIF (NEW!)\n";
echo "\n";
echo "BUG! Why new professors instead of reusing Fares, Farid, etc.?\n\n";

echo "ANSWER: The professors from 08:00 and 09:40 have count=2 now\n";
echo "But 11:20 is a DIFFERENT module (Compilation)\n";
echo "Different modules might have different GROUPS assigned!\n\n";

echo "The issue: 11:20 Compilation might be for DIFFERENT specialites/niveaux\n";
echo "And those specialites have DIFFERENT professors assigned to them!\n";
